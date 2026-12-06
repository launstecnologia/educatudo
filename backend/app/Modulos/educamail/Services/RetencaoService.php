<?php

namespace App\Modulos\EducaMail\Services;

use PDO;

/**
 * Minimização e retenção (LGPD):
 * - corpo de mensagem crítica (código, link de senha) é apagado 1 dia após qualquer estado final ou após expirar;
 * - mensagens em estado final (inclusive DLQ) mais antigas que a retenção da escola são excluídas com anexos, eventos e destinatários;
 * - o público congelado de campanhas encerradas sai junto;
 * - supressões temporárias vencidas saem da lista.
 */
final class RetencaoService
{
    private const FINAIS = "'accepted', 'relayed', 'bounced', 'complained', 'suppressed', 'failed', 'cancelled', 'unknown'";
    private const LOTE = 500;

    public function __construct(private Contexto $ctx)
    {
    }

    /** @return array{corpos:int,mensagens:int,anexos:int,supressoes:int} */
    public function executar(int $retencaoDias): array
    {
        $t = $this->ctx->tenant;
        $retencaoDias = max(30, min(3650, $retencaoDias));
        $corpos = $t->exec("UPDATE educamail_mensagens SET corpo_html = NULL, corpo_texto = NULL
                WHERE categoria = 'critica' AND (corpo_html IS NOT NULL OR corpo_texto IS NOT NULL)
                AND (
                    (estado IN (" . self::FINAIS . ") AND atualizado_em < DATE_SUB(NOW(), INTERVAL 1 DAY))
                    OR (expira_em IS NOT NULL AND expira_em < DATE_SUB(NOW(), INTERVAL 1 DAY))
                )");

        $mensagens = 0;
        $anexos = 0;
        $base = realpath(EducaMailService::diretorioAnexos());
        $sel = $t->prepare('SELECT id FROM educamail_mensagens WHERE estado IN (' . self::FINAIS . ')
                AND criado_em < DATE_SUB(NOW(), INTERVAL :d DAY) ORDER BY id LIMIT ' . self::LOTE);
        do {
            $sel->execute([':d' => $retencaoDias]);
            $ids = array_map('intval', $sel->fetchAll(PDO::FETCH_COLUMN));
            if (!$ids) {
                break;
            }
            $lista = implode(',', $ids);
            $caminhos = $t->query("SELECT DISTINCT caminho_relativo FROM educamail_anexos WHERE mensagem_id IN ($lista)")->fetchAll(PDO::FETCH_COLUMN);
            $t->exec("UPDATE educamail_campanha_destinatarios SET mensagem_id = NULL WHERE mensagem_id IN ($lista)");
            $mensagens += $t->exec("DELETE FROM educamail_mensagens WHERE id IN ($lista)");
            $emUso = $t->prepare('SELECT 1 FROM educamail_anexos WHERE caminho_relativo = :c LIMIT 1');
            $trava = $t->prepare('SELECT GET_LOCK(:n, 5)');
            $solta = $t->prepare('SELECT RELEASE_LOCK(:n)');
            foreach ($caminhos as $rel) {
                $lock = EducaMailService::nomeLockAnexo((string) $rel);
                $trava->execute([':n' => $lock]);
                if ((int) $trava->fetchColumn() !== 1) {
                    continue;
                }
                try {
                    $emUso->execute([':c' => $rel]);
                    if ($emUso->fetchColumn()) {
                        continue;
                    }
                    $arquivo = $base ? realpath($base . '/' . $rel) : false;
                    if ($arquivo && str_starts_with($arquivo, $base . DIRECTORY_SEPARATOR) && is_file($arquivo) && @unlink($arquivo)) {
                        $anexos++;
                    }
                } finally {
                    $solta->execute([':n' => $lock]);
                    $solta->fetchColumn();
                }
            }
        } while (count($ids) === self::LOTE);

        $t->prepare("DELETE d FROM educamail_campanha_destinatarios d JOIN educamail_campanhas c ON c.id = d.campanha_id
                WHERE c.estado IN ('concluida', 'cancelada') AND c.atualizado_em < DATE_SUB(NOW(), INTERVAL :d DAY)")
            ->execute([':d' => $retencaoDias]);

        $supressoes = $t->exec('DELETE FROM educamail_supressoes WHERE expira_em IS NOT NULL AND expira_em < NOW()');
        return ['corpos' => (int) $corpos, 'mensagens' => $mensagens, 'anexos' => $anexos, 'supressoes' => (int) $supressoes];
    }
}
