<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Oci\ClienteOciLogs;
use App\Modulos\EducaMail\Suporte\Catalogo;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use PDO;

/**
 * Não há webhook OCI de entrega: o job consulta o Logging Search por janela com sobreposição,
 * deduplica pelo id do evento (UNIQUE) e concilia na escola dona do Message-ID assinado.
 * open/click só viram evento informativo — nunca "lido".
 */
final class LogsOciService
{
    public const SOBREPOSICAO_SEGUNDOS = 600;
    public const JANELA_MAXIMA_SEGUNDOS = 6 * 3600;

    public function __construct(private PDO $master)
    {
    }

    /** Coleta uma janela a partir do checkpoint. @return array{eventos:int,novos:int} */
    public function coletar(ClienteOciLogs $cliente, string $compartimento, ?\DateTimeImmutable $agora = null): array
    {
        $agora ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $st = $this->master->prepare("SELECT ate FROM educamail_checkpoints WHERE fonte = 'oci_logs'");
        $st->execute();
        $ate = $st->fetchColumn();
        $inicio = $ate ? (new \DateTimeImmutable((string) $ate, new \DateTimeZone('UTC')))->modify('-' . self::SOBREPOSICAO_SEGUNDOS . ' seconds') : $agora->modify('-1 hour');
        $fim = $agora->modify('-60 seconds');
        if ($fim->getTimestamp() - $inicio->getTimestamp() > self::JANELA_MAXIMA_SEGUNDOS) {
            $fim = $inicio->modify('+' . self::JANELA_MAXIMA_SEGUNDOS . ' seconds');
        }
        try {
            $registros = $cliente->buscar(ClienteOciLogs::consultaEmailDelivery($compartimento), $inicio, $fim);
            $novos = 0;
            foreach ($registros as $r) {
                $novos += $this->registrar($r) ? 1 : 0;
            }
            $this->checkpoint($fim, true, count($registros) . ' eventos lidos, ' . $novos . ' novos.');
            return ['eventos' => count($registros), 'novos' => $novos];
        } catch (\Throwable $e) {
            $this->checkpoint(null, false, Sanitizador::erro($e->getMessage()));
            throw $e;
        }
    }

    /** Grava um registro do Logging Search. Devolve false se já existia (dedupe). */
    public function registrar(array $registro): bool
    {
        $log = isset($registro['logContent']) && is_array($registro['logContent']) ? $registro['logContent'] : $registro;
        $dados = is_array($log['data'] ?? null) ? $log['data'] : [];
        $eventoId = (string) ($log['id'] ?? '');
        if ($eventoId === '') {
            $eventoId = 'h' . hash('sha256', json_encode($log) ?: '');
        }
        $acao = strtolower((string) ($dados['action'] ?? ''));
        if ($acao === '') {
            $acao = str_ends_with((string) ($log['type'] ?? ''), 'outboundrelayed') ? 'relay' : 'accept';
        }
        $messageId = (string) ($dados['messageId'] ?? '');
        $alvo = $messageId !== '' ? FilaService::lerMessageId($messageId) : null;
        $destinatario = (string) ($dados['recipient'] ?? '');
        $tipoErro = (string) ($dados['errorType'] ?? '');
        $detalhe = trim(implode(' ', array_filter([
            $dados['bounceCategory'] ?? null, $dados['bounceCode'] ?? null, $dados['smtpStatus'] ?? null, $dados['receivingDomain'] ?? null,
        ])));
        $quando = self::dataLocal((string) ($log['time'] ?? $dados['reportGeneratedTime'] ?? ''));
        $st = $this->master->prepare('INSERT IGNORE INTO educamail_eventos_oci (evento_id, acao, message_id, escola_id, mensagem_id, destinatario_hash, tipo_erro, detalhe, conciliado, ocorrido_em)
                VALUES (:i, :a, :m, :e, :g, :d, :t, :x, :c, :q)');
        $st->execute([
            ':i' => mb_substr($eventoId, 0, 190), ':a' => mb_substr($acao, 0, 30), ':m' => $messageId !== '' ? mb_substr($messageId, 0, 255) : null,
            ':e' => $alvo['escola'] ?? null, ':g' => $alvo['mensagem'] ?? null, ':d' => $destinatario !== '' ? Sanitizador::hashEmail($destinatario) : null,
            ':t' => $tipoErro !== '' ? mb_substr($tipoErro, 0, 60) : null, ':x' => $detalhe !== '' ? Sanitizador::erro($detalhe) : null,
            ':c' => $alvo && $alvo['escola'] > 0 ? 0 : 1, ':q' => $quando,
        ]);
        if ($st->rowCount() === 1 && $alvo && $alvo['escola'] === 0) {
            [, $novo] = self::mapear($acao, $tipoErro);
            if ($novo !== null) {
                $this->master->prepare('UPDATE educamail_envios_institucionais SET estado = :s WHERE id = :id')->execute([':s' => $novo, ':id' => $alvo['mensagem']]);
            }
        }
        if ($st->rowCount() === 1 && $destinatario !== '' && in_array($acao, ['bounce', 'complaint'], true) && ($acao === 'complaint' || strtolower($tipoErro) === 'hard')) {
            SupressaoService::registrarGlobal($this->master, $destinatario, $acao === 'complaint' ? 'reclamacao' : 'hard_bounce', 'oci_logs', $alvo['escola'] ?? null);
        }
        return $st->rowCount() === 1;
    }

    /** Aplica eventos pendentes de uma escola no banco dela. @return int eventos conciliados */
    public function conciliarEscola(Contexto $ctx, int $limite = 500): int
    {
        $st = $this->master->prepare('SELECT * FROM educamail_eventos_oci WHERE conciliado = 0 AND escola_id = :e ORDER BY ocorrido_em, id LIMIT ' . (int) $limite);
        $st->execute([':e' => $ctx->escolaId]);
        $eventos = $st->fetchAll(PDO::FETCH_ASSOC);
        $servico = new EducaMailService($ctx);
        $supressoes = new SupressaoService($ctx);
        $marcar = $this->master->prepare('UPDATE educamail_eventos_oci SET conciliado = 1 WHERE id = :i');
        foreach ($eventos as $ev) {
            $mensagemId = (int) $ev['mensagem_id'];
            $q = $ctx->tenant->prepare('SELECT m.id, m.estado, m.message_id_header, d.email FROM educamail_mensagens m LEFT JOIN educamail_destinatarios d ON d.mensagem_id = m.id WHERE m.id = :id LIMIT 1');
            $q->execute([':id' => $mensagemId]);
            $msg = $q->fetch(PDO::FETCH_ASSOC);
            if ($msg && (!$msg['message_id_header'] || strcasecmp(trim((string) $ev['message_id'], '<> '), (string) $msg['message_id_header']) !== 0)) {
                $msg = null;
            }
            if ($msg) {
                [$tipo, $novoEstado] = self::mapear((string) $ev['acao'], (string) $ev['tipo_erro']);
                $servico->evento($mensagemId, $tipo, 'oci_logs', trim(($ev['tipo_erro'] ? $ev['tipo_erro'] . ' ' : '') . (string) $ev['detalhe']) ?: null, 'oci:' . $ev['evento_id'], (string) $ev['ocorrido_em']);
                if ($novoEstado !== null && self::podeAvancar((string) $msg['estado'], $novoEstado)) {
                    $ctx->tenant->prepare('UPDATE educamail_mensagens SET estado = :s, erro_sanitizado = :e WHERE id = :id')
                        ->execute([':s' => $novoEstado, ':e' => in_array($novoEstado, ['bounced', 'complained', 'suppressed', 'failed'], true) ? Sanitizador::erro(trim($ev['tipo_erro'] . ' ' . $ev['detalhe'])) : null, ':id' => $mensagemId]);
                    $ctx->tenant->prepare('UPDATE educamail_destinatarios SET estado = :s WHERE mensagem_id = :id')->execute([':s' => $novoEstado, ':id' => $mensagemId]);
                }
                $email = (string) $msg['email'];
                if ($email !== '') {
                    match (true) {
                        $ev['acao'] === 'bounce' && strtolower((string) $ev['tipo_erro']) === 'hard' => $supressoes->registrar($email, 'hard_bounce', 'todos', 'oci_logs'),
                        $ev['acao'] === 'bounce' => $supressoes->registrar($email, 'soft_bounce', 'todos', 'oci_logs'),
                        $ev['acao'] === 'complaint' => $supressoes->registrar($email, 'reclamacao', 'nao_critico', 'oci_logs'),
                        $ev['acao'] === 'unsubscribe' => DescadastroService::aplicar($ctx->tenant, $mensagemId, 'oci'),
                        default => null,
                    };
                }
            }
            $marcar->execute([':i' => (int) $ev['id']]);
        }
        return count($eventos);
    }

    /** @return list<int> escolas com eventos a conciliar */
    public function escolasPendentes(): array
    {
        return array_map('intval', $this->master->query('SELECT DISTINCT escola_id FROM educamail_eventos_oci WHERE conciliado = 0 AND escola_id > 0')->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Importa a lista de supressão da OCI (escopo real do provedor) para a lista global. */
    public function importarSupressoes(\App\Modulos\EducaMail\Oci\ClienteOciEmail $cliente): int
    {
        $st = $this->master->prepare("SELECT ate FROM educamail_checkpoints WHERE fonte = 'oci_supressoes'");
        $st->execute();
        $desde = $st->fetchColumn();
        $inicio = gmdate('Y-m-d\TH:i:s\Z');
        $n = 0;
        foreach ($cliente->listarSupressoes($desde ? gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $desde . ' UTC') - 3600) : null) as $s) {
            if (empty($s['emailAddress'])) {
                continue;
            }
            $motivo = match (strtoupper((string) ($s['reason'] ?? ''))) {
                'HARDBOUNCE' => 'hard_bounce',
                'COMPLAINT' => 'reclamacao',
                'UNSUBSCRIBE' => 'descadastro',
                'SOFTBOUNCE' => 'soft_bounce',
                'MANUAL' => 'manual',
                default => 'oci',
            };
            SupressaoService::registrarGlobal($this->master, (string) $s['emailAddress'], $motivo, 'oci_lista', null, (string) ($s['id'] ?? ''));
            $n++;
        }
        $this->master->prepare("INSERT INTO educamail_checkpoints (fonte, ate, ultima_execucao_em, ultima_execucao_ok, mensagem) VALUES ('oci_supressoes', :a, NOW(), 1, :m)
                ON DUPLICATE KEY UPDATE ate = VALUES(ate), ultima_execucao_em = NOW(), ultima_execucao_ok = 1, mensagem = VALUES(mensagem)")
            ->execute([':a' => str_replace(['T', 'Z'], [' ', ''], $inicio), ':m' => $n . ' supressões lidas.']);
        return $n;
    }

    /** @return array{0:string,1:?string} tipo do evento e novo estado (null = só informativo) */
    public static function mapear(string $acao, string $tipoErro): array
    {
        return match ($acao) {
            'accept' => $tipoErro === '' ? ['accepted', 'accepted'] : (stripos($tipoErro, 'suppress') !== false ? ['suppressed', 'suppressed'] : ['failed', 'failed']),
            'relay' => ['relayed', 'relayed'],
            'bounce' => strtolower($tipoErro) === 'soft' ? ['soft_bounce', null] : ['bounced', 'bounced'],
            'complaint' => ['complained', 'complained'],
            'unsubscribe' => ['unsubscribe', null],
            'open' => ['open', null],
            'click' => ['click', null],
            default => [mb_substr($acao, 0, 20), null],
        };
    }

    /** Eventos fora de ordem: só avança para estado de peso maior ou igual. */
    public static function podeAvancar(string $atual, string $novo): bool
    {
        if (in_array($atual, ['cancelled'], true)) {
            return false;
        }
        return (Catalogo::PESO_ESTADO[$novo] ?? 0) > (Catalogo::PESO_ESTADO[$atual] ?? 0);
    }

    private function checkpoint(?\DateTimeImmutable $ate, bool $ok, string $mensagem): void
    {
        if ($ate !== null) {
            $this->master->prepare("INSERT INTO educamail_checkpoints (fonte, ate, ultima_execucao_em, ultima_execucao_ok, mensagem) VALUES ('oci_logs', :a, NOW(), :ok, :m)
                    ON DUPLICATE KEY UPDATE ate = VALUES(ate), ultima_execucao_em = NOW(), ultima_execucao_ok = VALUES(ultima_execucao_ok), mensagem = VALUES(mensagem)")
                ->execute([':a' => $ate->format('Y-m-d H:i:s'), ':ok' => $ok ? 1 : 0, ':m' => $mensagem]);
            return;
        }
        $this->master->prepare("UPDATE educamail_checkpoints SET ultima_execucao_em = NOW(), ultima_execucao_ok = 0, mensagem = :m WHERE fonte = 'oci_logs'")->execute([':m' => $mensagem]);
    }

    /** Horário do evento (ISO 8601 com fuso) convertido para America/Sao_Paulo, o fuso das conexões (-03:00). */
    private static function dataLocal(string $valor): string
    {
        $ts = $valor !== '' ? strtotime($valor) : false;
        return (new \DateTimeImmutable('@' . ($ts ?: time())))->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('Y-m-d H:i:s');
    }
}
