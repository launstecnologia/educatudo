<?php

namespace App\Modulos\EducaConnect\Services;

use App\Core\DatabaseManager;
use PDO;

final class RecepcaoService
{
    public function __construct(private PDO $master, private DatabaseManager $conexoes)
    {
    }

    public function processarProximo(): bool
    {
        $this->master->beginTransaction();
        try {
            $evento = $this->master->query("SELECT * FROM ec_eventos_recebidos WHERE estado='pendente' AND disponivel_em<=UTC_TIMESTAMP() ORDER BY id LIMIT 1 FOR UPDATE SKIP LOCKED")->fetch(PDO::FETCH_ASSOC);
            if (!$evento) {
                $this->master->commit();
                return false;
            }
            $lote = json_decode(IntegracaoMetaService::decifrar($evento['conteudo_cifrado']), true, 512, JSON_THROW_ON_ERROR);
            $estado = 'concluido';
            foreach ($lote['entry'] as $entrada) {
                foreach ($entrada['changes'] ?? [] as $mudanca) {
                    if (($mudanca['field'] ?? '') !== 'messages') {
                        continue;
                    }
                    $valor = $mudanca['value'];
                    $numero = (string) ($valor['metadata']['phone_number_id'] ?? '');
                    $busca = $this->master->prepare("SELECT escola_id FROM ec_ativos a JOIN escolas e ON e.id=a.escola_id AND e.ativo=1 WHERE a.tipo='numero' AND a.identificador=? AND a.conta_mensagens=? AND a.ativo=1");
                    $busca->execute([$numero, $entrada['id']]);
                    $escola = $busca->fetchColumn();
                    if (!$escola) {
                        $estado = 'quarentena';
                        continue;
                    }
                    $tenant = $this->conexoes->getConnectionForTenant((int) $escola)->getPdo();
                    if ((string) $tenant->query("SELECT config_value FROM config_layout WHERE config_key='module_educaconnect'")->fetchColumn() !== '1') {
                        $estado = 'quarentena';
                        continue;
                    }
                    foreach ($valor['messages'] ?? [] as $mensagem) {
                        self::receberMensagem($tenant, $numero, $mensagem);
                        TempoRealService::publicar($tenant,(int) $escola,$numero,$mensagem['id']);
                    }
                    foreach ($valor['statuses'] ?? [] as $status) {
                        self::receberStatus($tenant, $numero, $status);
                        TempoRealService::publicar($tenant,(int) $escola,$numero,$status['id']);
                    }
                }
            }
            $this->master->prepare('UPDATE ec_eventos_recebidos SET estado=? WHERE id=?')->execute([$estado, $evento['id']]);
            $this->master->commit();
        } catch (\Throwable $erro) {
            if ($this->master->inTransaction()) {
                $this->master->rollBack();
            }
            if (empty($evento['id'])) {
                throw $erro;
            }
            $tentar = $this->master->prepare("UPDATE ec_eventos_recebidos SET estado=IF(tentativas>=7,'falha','pendente'), disponivel_em=TIMESTAMPADD(SECOND,?,UTC_TIMESTAMP()),tentativas=tentativas+1 WHERE id=? AND estado='pendente' AND tentativas=?");
            $tentar->execute([min(3600, 10 * 2 ** (int) $evento['tentativas']) + random_int(1, 10), $evento['id'], $evento['tentativas']]);
        }
        return true;
    }

    public static function receberMensagem(PDO $pdo, string $numero, array $mensagem): void
    {
        $pdo->beginTransaction();
        try {
            $data = gmdate('Y-m-d H:i:s', (int) $mensagem['timestamp']);
            $departamento = $pdo->query('SELECT MIN(id) FROM ec_departamentos')->fetchColumn() ?: null;
            if (!$departamento) {
                $pdo->prepare("INSERT INTO ec_departamentos (nome) VALUES ('Atendimento')")->execute();
                $departamento = $pdo->lastInsertId() ?: null;
            }
            $conversa = $pdo->prepare('INSERT INTO ec_conversas (numero_meta,contato,ultima_entrada,departamento_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id),ultima_entrada=GREATEST(COALESCE(ultima_entrada,?),?)');
            $conversa->execute([$numero, $mensagem['from'], $data, $departamento, $data, $data]);
            $id = $pdo->lastInsertId();
            $tipoMsg = (string) ($mensagem['type'] ?? 'text');
            $payloadTipo = $mensagem[$tipoMsg] ?? [];
            if (!is_array($payloadTipo)) {
                $payloadTipo = [];
            }
            $gravar = $pdo->prepare("INSERT INTO ec_mensagens (conversa_id,numero_meta,id_meta,direcao,tipo,conteudo,estado,criada_em) VALUES (?,?,?,'entrada',?,?,'recebida',?) ON DUPLICATE KEY UPDATE id=id");
            $gravar->execute([$id, $numero, $mensagem['id'], $tipoMsg, json_encode($payloadTipo, JSON_THROW_ON_ERROR), $data]);
            if ($gravar->rowCount() === 1) {
                $reabrir = $pdo->prepare("UPDATE ec_conversas SET estado='aguardando',versao=versao+1 WHERE id=? AND estado='resolvida' AND ultima_entrada=?");
                $reabrir->execute([$id, $data]);
                $resumo = MensagemService::resumoDeMensagem($tipoMsg, $payloadTipo, 'entrada');
                $msgs = new MensagemService($pdo);
                $msgs->atualizarPreview((int) $id, $resumo, true);
                $msgs->garantirProtocolo((int) $id);
            }
            $pdo->commit();
            try {
                $operacao = new OperacaoService($pdo);
                $operacao->marcarSla((int) $id);
                $operacao->distribuir((int) $id);
            } catch (\Throwable $erroOperacao) {
                // Migration de operação ainda não aplicada: a mensagem já foi gravada.
            }
        } catch (\Throwable $erro) {
            $pdo->rollBack();
            throw $erro;
        }
    }

    /** Atualiza recibo de saída (enviado/entregue/lido) sem exigir a mensagem ainda existir. */
    public static function atualizarStatusSaida(PDO $pdo, string $numero, string $idMeta, string $estado): bool
    {
        if (!in_array($estado, ['sent', 'delivered', 'read', 'failed'], true) || $idMeta === '' || strlen($idMeta) > 255) {
            return false;
        }
        // accepted/sent → delivered → read (não regride).
        $sql = "UPDATE ec_mensagens SET estado=?
                WHERE numero_meta=? AND id_meta=? AND direcao='saida'
                  AND estado <> 'read'
                  AND (estado <> 'delivered' OR ?='read')
                  AND (estado <> 'failed' OR ? IN ('delivered','read'))
                  AND (estado NOT IN ('accepted','sent') OR ? IN ('sent','delivered','read','failed'))";
        $comando = $pdo->prepare($sql);
        $comando->execute([$estado, $numero, $idMeta, $estado, $estado, $estado]);
        if ($comando->rowCount() > 0 && in_array($estado, ['failed', 'delivered', 'read'], true)) {
            $pdo->prepare(
                "UPDATE ec_reservas r JOIN ec_mensagens m ON m.id=r.mensagem_id SET r.estado=IF(m.estado='failed','liberado','observado')
                 WHERE m.numero_meta=? AND m.id_meta=? AND m.estado IN ('failed','delivered','read') AND r.estado<>'conciliado'"
            )->execute([$numero, $idMeta]);
        }
        return $comando->rowCount() > 0;
    }

    private static function receberStatus(PDO $pdo, string $numero, array $evento): void
    {
        $estado = $evento['status'] ?? '';
        if (!in_array($estado, ['sent','delivered','read','failed'], true)) {
            return;
        }
        $referencia = (string) ($evento['biz_opaque_callback_data'] ?? '');
        if (ctype_digit($referencia)) {
            $reconciliar = $pdo->prepare("UPDATE ec_mensagens SET id_meta=? WHERE id=? AND numero_meta=? AND id_meta IS NULL AND direcao='saida' AND estado IN ('sending','unknown')");
            $reconciliar->execute([$evento['id'], $referencia, $numero]);
        }
        if (!self::atualizarStatusSaida($pdo, $numero, (string) $evento['id'], $estado)) {
            $consulta = $pdo->prepare('SELECT 1 FROM ec_mensagens WHERE numero_meta=? AND id_meta=?');
            $consulta->execute([$numero, $evento['id']]);
            if (!$consulta->fetchColumn()) {
                throw new \RuntimeException('Status aguarda reconciliação.');
            }
        }
    }
}
