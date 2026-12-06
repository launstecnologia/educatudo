<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use PDO;

/**
 * Supressões por escopo. todos: bloqueia tudo (hard bounce, manual);
 * nao_critico: bloqueia transacional e marketing (reclamação); marketing: só campanhas (descadastro).
 * A lista global do master espelha a supressão da OCI, que vale para a conta inteira.
 */
final class SupressaoService
{
    public const LIMITE_SOFT_BOUNCE = 3;

    public function __construct(private Contexto $ctx)
    {
    }

    /** @return string|null motivo da supressão, ou null se pode enviar */
    public function motivo(string $email, string $categoria): ?string
    {
        $email = ValidadorEmail::normalizar($email);
        $escopos = match ($categoria) {
            'critica' => ['todos'],
            'transacional' => ['todos', 'nao_critico'],
            default => ['todos', 'nao_critico', 'marketing'],
        };
        $marcadores = implode(',', array_fill(0, count($escopos), '?'));
        $st = $this->ctx->tenant->prepare("SELECT motivo FROM educamail_supressoes WHERE email = ? AND escopo IN ($marcadores) AND (expira_em IS NULL OR expira_em > NOW()) AND contagem >= CASE WHEN motivo = 'soft_bounce' THEN " . self::LIMITE_SOFT_BOUNCE . " ELSE 1 END LIMIT 1");
        $st->execute(array_merge([$email], $escopos));
        $local = $st->fetchColumn();
        if ($local) {
            return (string) $local;
        }
        if ($categoria === 'marketing') {
            $st = $this->ctx->tenant->prepare("SELECT 1 FROM educamail_descadastros WHERE email = :e AND categoria = 'marketing'");
            $st->execute([':e' => $email]);
            if ($st->fetchColumn()) {
                return 'descadastro';
            }
        }
        $st = $this->ctx->master()->prepare('SELECT motivo FROM educamail_supressoes_globais WHERE email_hash = :h');
        $st->execute([':h' => Sanitizador::hashEmail($email)]);
        $global = $st->fetchColumn();
        if ($global && ($categoria !== 'critica' || in_array($global, ['hard_bounce', 'manual', 'oci'], true))) {
            return 'global_' . $global;
        }
        return null;
    }

    public function registrar(string $email, string $motivo, string $escopo, string $origem): void
    {
        $email = ValidadorEmail::normalizar($email);
        if (!ValidadorEmail::endereco($email)) {
            return;
        }
        $expira = $motivo === 'soft_bounce' ? date('Y-m-d H:i:s', time() + 7 * 86400) : null;
        $this->ctx->tenant->prepare('INSERT INTO educamail_supressoes (email, motivo, escopo, origem, contagem, expira_em) VALUES (:e, :m, :s, :o, 1, :x)
                ON DUPLICATE KEY UPDATE
                    contagem = IF(motivo = VALUES(motivo) AND (expira_em IS NULL OR expira_em > NOW()), LEAST(contagem + 1, 65535), IF(motivo <> \'soft_bounce\' AND VALUES(motivo) = \'soft_bounce\', contagem, 1)),
                    motivo = IF(motivo <> \'soft_bounce\' AND VALUES(motivo) = \'soft_bounce\', motivo, VALUES(motivo)),
                    expira_em = IF(motivo = \'soft_bounce\', VALUES(expira_em), NULL),
                    origem = VALUES(origem)')
            ->execute([':e' => $email, ':m' => $motivo, ':s' => $escopo, ':o' => $origem, ':x' => $expira]);
    }

    public static function registrarGlobal(PDO $master, string $email, string $motivo, string $origem, ?int $escolaId = null, ?string $ociId = null): void
    {
        $email = ValidadorEmail::normalizar($email);
        $master->prepare('INSERT INTO educamail_supressoes_globais (email_hash, email, motivo, origem, oci_suppression_id, escola_origem_id) VALUES (:h, :e, :m, :o, :i, :s)
                ON DUPLICATE KEY UPDATE motivo = VALUES(motivo), oci_suppression_id = COALESCE(VALUES(oci_suppression_id), oci_suppression_id)')
            ->execute([':h' => Sanitizador::hashEmail($email), ':e' => $email, ':m' => $motivo, ':o' => $origem, ':i' => $ociId, ':s' => $escolaId]);
    }

    public function remover(int $id, ?int $usuarioId): bool
    {
        $st = $this->ctx->tenant->prepare('SELECT email, motivo FROM educamail_supressoes WHERE id = :i');
        $st->execute([':i' => $id]);
        $linha = $st->fetch(PDO::FETCH_ASSOC);
        if (!$linha) {
            return false;
        }
        if ($linha['motivo'] === 'reclamacao') {
            throw new \InvalidArgumentException('Reclamação de spam não pode ser removida pela escola.');
        }
        $this->ctx->tenant->prepare('DELETE FROM educamail_supressoes WHERE id = :i')->execute([':i' => $id]);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'supressao_removida', Sanitizador::mascararEmail($linha['email']) . ' (' . $linha['motivo'] . ')');
        return true;
    }

    /** @param 'supressoes'|'descadastros'|'consentimentos' $lista */
    public function listar(string $lista, string $busca, int $pagina, int $porPagina = 10): array
    {
        [$tabela, $colunas, $ordem] = self::lista($lista);
        [$where, $p] = self::filtroBusca($busca);
        $st = $this->ctx->tenant->prepare("SELECT $colunas FROM $tabela WHERE $where ORDER BY $ordem DESC LIMIT " . (int) $porPagina . ' OFFSET ' . (int) max(0, ($pagina - 1) * $porPagina));
        $st->execute($p);
        $linhas = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($linhas as &$l) {
            $l['email_mascarado'] = Sanitizador::mascararEmail((string) $l['email']);
            unset($l['email']);
        }
        return $linhas;
    }

    public function contar(string $lista, string $busca): int
    {
        [$tabela] = self::lista($lista);
        [$where, $p] = self::filtroBusca($busca);
        $st = $this->ctx->tenant->prepare("SELECT COUNT(*) FROM $tabela WHERE $where");
        $st->execute($p);
        return (int) $st->fetchColumn();
    }

    /** Busca só por e-mail completo: a lista não serve para descobrir endereços. */
    private static function filtroBusca(string $busca): array
    {
        $email = ValidadorEmail::normalizar($busca);
        return $email !== '' ? ['email = :e', [':e' => $email]] : ['1 = 1', []];
    }

    private static function lista(string $lista): array
    {
        return match ($lista) {
            'descadastros' => ['educamail_descadastros', 'id, email, categoria, origem, criado_em', 'id'],
            'consentimentos' => ['educamail_consentimentos', 'id, email, base_legal, origem, registrado_em, revogado_em', 'id'],
            default => ['educamail_supressoes', 'id, email, motivo, escopo, origem, contagem, expira_em, criado_em', 'id'],
        };
    }

    public function revogarConsentimento(int $id, ?int $usuarioId): void
    {
        $st = $this->ctx->tenant->prepare('UPDATE educamail_consentimentos SET revogado_em = NOW() WHERE id = :i AND revogado_em IS NULL');
        $st->execute([':i' => $id]);
        if ($st->rowCount() !== 1) {
            throw new \InvalidArgumentException('Consentimento não encontrado ou já revogado.');
        }
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'consentimento_revogado', '#' . $id);
    }

    public function adicionarManual(string $email, ?int $usuarioId): void
    {
        if (!ValidadorEmail::endereco(ValidadorEmail::normalizar($email))) {
            throw new \InvalidArgumentException('E-mail inválido.');
        }
        $this->registrar($email, 'manual', 'todos', 'escola');
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'supressao_manual', Sanitizador::mascararEmail($email));
    }
}
