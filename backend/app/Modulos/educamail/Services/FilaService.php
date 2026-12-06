<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Cofre;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Transporte\FabricaTransporte;
use App\Modulos\EducaMail\Transporte\MensagemPronta;
use App\Modulos\EducaMail\Transporte\ResultadoTransporte;
use PDO;

/**
 * Worker da outbox de uma escola. Claim com FOR UPDATE SKIP LOCKED + lease; antes de chamar o
 * provedor grava fase=submetendo. Lease vencida nessa fase vira unknown (pode ter saído): nunca
 * reenviamos às cegas. Falta de quota/taxa adia sem gastar tentativa.
 */
final class FilaService
{
    public const LEASE_SEGUNDOS = 300;
    public const BACKOFF = [60, 300, 900, 3600, 10800, 21600];

    private string $token;
    private ConfiguracaoMasterService $cfgMaster;
    private ConfiguracaoEscolaService $cfgEscola;
    private ControleEscolaService $controle;
    private QuotaService $quota;

    public function __construct(private Contexto $ctx, ?\App\Modulos\EducaMail\Suporte\ResolvedorDns $dns = null)
    {
        $this->token = bin2hex(random_bytes(16));
        $this->cfgMaster = new ConfiguracaoMasterService($ctx->master());
        $this->cfgEscola = new ConfiguracaoEscolaService($ctx, $dns);
        $this->controle = new ControleEscolaService($ctx->master());
        $this->quota = new QuotaService($ctx->master());
    }

    /** @return array{processadas:int,aceitas:int,adiadas:int,falhas:int,incertas:int} */
    public function processar(int $limite = 20): array
    {
        $this->recuperarLeases();
        $this->expirar();
        $stats = ['processadas' => 0, 'aceitas' => 0, 'adiadas' => 0, 'falhas' => 0, 'incertas' => 0];
        foreach ($this->reivindicar($limite) as $id) {
            $estado = $this->processarId($id);
            $stats['processadas']++;
            $chave = match ($estado) {
                'accepted', 'suppressed' => 'aceitas',
                'deferred', 'queued' => 'adiadas',
                'unknown' => 'incertas',
                default => 'falhas',
            };
            $stats[$chave]++;
        }
        return $stats;
    }

    public function recuperarLeases(): void
    {
        $t = $this->ctx->tenant;
        $t->exec("UPDATE educamail_mensagens SET estado = 'unknown', fase = NULL, bloqueado_ate = NULL, bloqueado_por = NULL,
                  erro_sanitizado = 'Worker interrompido durante a submissão: resultado incerto, conferir nos logs do provedor.'
                  WHERE estado = 'processing' AND fase = 'submetendo' AND bloqueado_ate < NOW()");
        $t->exec("UPDATE educamail_mensagens SET estado = 'deferred', fase = NULL, bloqueado_ate = NULL, bloqueado_por = NULL
                  WHERE estado = 'processing' AND (fase IS NULL OR fase <> 'submetendo') AND bloqueado_ate < NOW()");
        $this->sincronizarDestinatarios();
    }

    public function expirar(): void
    {
        $this->ctx->tenant->exec("UPDATE educamail_mensagens SET estado = 'failed', erro_sanitizado = 'Expirou antes do envio.'
                  WHERE estado IN ('queued', 'deferred') AND expira_em IS NOT NULL AND expira_em < NOW()");
        $this->sincronizarDestinatarios();
    }

    /** @return list<int> */
    public function reivindicar(int $limite): array
    {
        $t = $this->ctx->tenant;
        $t->beginTransaction();
        try {
            $limite = max(1, min(500, $limite));
            // Um estado por consulta: com IN o MySQL ordena fora do índice e o FOR UPDATE trava todas as linhas elegíveis.
            $candidatas = [];
            $st = $t->prepare('SELECT id, prioridade, disponivel_em FROM educamail_mensagens
                               WHERE estado = :e AND na_dlq = 0 AND disponivel_em <= NOW()
                               ORDER BY prioridade, disponivel_em, id LIMIT ' . $limite . ' FOR UPDATE SKIP LOCKED');
            foreach (['queued', 'deferred'] as $estado) {
                $st->execute([':e' => $estado]);
                array_push($candidatas, ...$st->fetchAll(PDO::FETCH_ASSOC));
            }
            usort($candidatas, static fn($a, $b) => [(int) $a['prioridade'], $a['disponivel_em'], (int) $a['id']] <=> [(int) $b['prioridade'], $b['disponivel_em'], (int) $b['id']]);
            $ids = array_map(static fn($c) => (int) $c['id'], array_slice($candidatas, 0, $limite));
            if ($ids) {
                $marc = implode(',', $ids);
                $up = $t->prepare("UPDATE educamail_mensagens SET estado = 'processing', fase = 'preparando', bloqueado_por = :tk,
                                   bloqueado_ate = DATE_ADD(NOW(), INTERVAL " . self::LEASE_SEGUNDOS . " SECOND) WHERE id IN ($marc)");
                $up->execute([':tk' => $this->token]);
            }
            $t->commit();
            return $ids;
        } catch (\Throwable $e) {
            $t->rollBack();
            throw $e;
        }
    }

    /** Reivindica uma mensagem específica (envio de teste síncrono) e processa. */
    public function processarAgora(int $id): string
    {
        $st = $this->ctx->tenant->prepare("UPDATE educamail_mensagens SET estado = 'processing', fase = 'preparando', bloqueado_por = :tk,
                bloqueado_ate = DATE_ADD(NOW(), INTERVAL " . self::LEASE_SEGUNDOS . " SECOND) WHERE id = :id AND estado IN ('queued', 'deferred')");
        $st->execute([':tk' => $this->token, ':id' => $id]);
        if ($st->rowCount() !== 1) {
            return (string) ($this->linha($id)['estado'] ?? 'desconhecida');
        }
        return $this->processarId($id);
    }

    private function processarId(int $id): string
    {
        $m = $this->linha($id);
        if (!$m || $m['estado'] !== 'processing' || $m['bloqueado_por'] !== $this->token) {
            return (string) ($m['estado'] ?? 'desconhecida');
        }
        $categoria = (string) $m['categoria'];
        $teste = $m['evento'] === 'teste_configuracao';
        $controle = $this->controle->obter($this->ctx->escolaId);
        $config = $this->cfgEscola->config();
        $institucional = false;

        if ((int) $controle['habilitado'] !== 1) {
            return $this->adiar($id, 3600, 'EducaMail desabilitado pela plataforma para esta escola.');
        }
        $suspenso = (int) $controle['suspenso'] === 1;
        // Escola desativada (pronto_teste depois de já ter sido ativada): drena o que entrou na fila enquanto estava ativa.
        $drenando = $config['estado'] === 'pronto_teste' && !empty($config['ativado_em']);
        $configOk = $config['estado'] === 'ativo' || $drenando || ($teste && $config['estado'] === 'pronto_teste');
        if ($suspenso || !$configOk) {
            if ($categoria === 'critica' && !$teste && (int) $controle['permite_fallback_critico'] === 1 && $this->institucionalDisponivel()) {
                $institucional = true;
            } else {
                return $this->adiar($id, $suspenso ? 1800 : 900, $suspenso ? 'Envio suspenso pela plataforma.' : 'Configuração de e-mail da escola não está ativa.');
            }
        }

        $destinatario = $this->destinatario($id);
        if (!$destinatario) {
            return $this->finalizar($id, 'failed', 'Mensagem sem destinatário.');
        }
        if (!$teste) {
            $motivo = (new SupressaoService($this->ctx))->motivo($destinatario['email'], $categoria);
            if ($motivo) {
                return $this->finalizar($id, 'suppressed', 'Destinatário suprimido: ' . $motivo);
            }
        }

        try {
            if ($institucional) {
                $p = $this->cfgMaster->provedor();
                $remetente = ['email' => (string) $p['remetente_institucional'], 'nome' => $this->controle->nomeEscola($this->ctx->escolaId) . ' via EducaTudo', 'reply_to' => null];
                try {
                    $remetente['reply_to'] = $this->cfgEscola->remetente((string) $m['departamento'])['reply_to'];
                } catch (\Throwable) {
                }
            } else {
                $remetente = $this->cfgEscola->remetente((string) $m['departamento']);
            }
        } catch (\Throwable $e) {
            return $this->adiar($id, 900, 'Remetente indisponível: ' . $e->getMessage());
        }
        $usaOci = $institucional || in_array($config['modalidade'], ['compartilhado', 'dominio_proprio'], true);
        if ($usaOci && !FabricaTransporte::simuladoHabilitado() && !(new DominioService($this->ctx->master(), null, new VerificadorDns(new \App\Modulos\EducaMail\Suporte\ResolvedorDnsSistema()), ''))->remetenteAtivo($remetente['email'], $institucional ? null : $this->ctx->escolaId)) {
            return $this->adiar($id, 900, 'Remetente ainda não aprovado na OCI: ' . $remetente['email']);
        }

        $cabecalhos = [];
        $html = (string) $m['corpo_html'];
        $texto = (string) $m['corpo_texto'];
        if ($categoria === 'marketing') {
            $url = (string) ($controle['url_publica'] ?? '');
            if ($url === '') {
                return $this->adiar($id, 3600, 'URL pública da escola desconhecida: abra a configuração de e-mail no painel para registrá-la.');
            }
            $link = DescadastroService::url($url, DescadastroService::token($this->ctx->escolaId, $id));
            $cabecalhos = DescadastroService::cabecalhos($link);
            $html .= '<p style="font-size:12px;color:#6b7280;margin-top:24px">Não quer mais receber comunicados como este? <a href="' . htmlspecialchars($link, ENT_QUOTES) . '">Descadastrar</a>.</p>';
            $texto .= "\n\n--\nPara não receber mais comunicados como este: " . $link;
        }
        $anexos = $this->anexos($id);
        if ($anexos === null) {
            return $this->finalizar($id, 'failed', 'Anexo ausente ou alterado no armazenamento.');
        }

        $provedor = $this->cfgMaster->provedor();
        $recusa = $this->quota->reservar($this->ctx->escolaId, $categoria, $controle, $provedor);
        if ($recusa !== null) {
            $espera = in_array($recusa, [QuotaService::MOTIVO_DIARIO, QuotaService::MOTIVO_DIARIO_GLOBAL], true)
                ? max(300, strtotime('tomorrow 00:05') - time()) : 60;
            return $this->adiar($id, $espera, 'Limite atingido (' . $recusa . ').');
        }

        $dominioRemetente = substr($remetente['email'], strrpos($remetente['email'], '@') + 1);
        $messageId = self::messageId($this->ctx->escolaId, $id, $dominioRemetente);
        $mensagem = new MensagemPronta($messageId, $remetente['email'], $remetente['nome'], [['email' => $destinatario['email'], 'nome' => $destinatario['nome']]],
            (string) $m['assunto'], $html, $texto, $m['reply_to'] ?: $remetente['reply_to'], $cabecalhos, $anexos);

        try {
            $transporte = FabricaTransporte::paraEscola($this->ctx->escolaId, $config, $this->cfgMaster, $this->cfgEscola, $institucional);
        } catch (\Throwable $e) {
            $this->quota->confirmar($this->ctx->escolaId, $categoria, false, true);
            return $this->adiar($id, 900, 'Transporte indisponível: ' . $e->getMessage());
        }

        try {
            $up = $this->ctx->tenant->prepare("UPDATE educamail_mensagens SET fase = 'submetendo', submetido_em = NOW(), remetente_email = :re, remetente_nome = :rn,
                    message_id_header = :mid, provedor = :pv, bloqueado_ate = DATE_ADD(NOW(), INTERVAL " . self::LEASE_SEGUNDOS . " SECOND)
                    WHERE id = :id AND bloqueado_por = :tk AND estado = 'processing'");
            $up->execute([':re' => $remetente['email'], ':rn' => $remetente['nome'], ':mid' => $messageId, ':pv' => $transporte->nome() . ($institucional ? '_institucional' : ''), ':id' => $id, ':tk' => $this->token]);
            $marcada = $up->rowCount() === 1;
        } catch (\Throwable $e) {
            $this->quota->confirmar($this->ctx->escolaId, $categoria, false, true);
            throw $e;
        }
        if (!$marcada) {
            $this->quota->confirmar($this->ctx->escolaId, $categoria, false, true);
            return (string) ($this->linha($id)['estado'] ?? 'desconhecida');
        }

        $resultado = $transporte->enviar($mensagem);
        return $this->aplicar($id, (int) $m['tentativas'], (int) $m['max_tentativas'], $categoria, $destinatario['email'], $resultado);
    }

    private function aplicar(int $id, int $tentativas, int $max, string $categoria, string $email, ResultadoTransporte $r): string
    {
        $servico = new EducaMailService($this->ctx);
        switch ($r->tipo) {
            case ResultadoTransporte::ACEITO:
                $this->quota->confirmar($this->ctx->escolaId, $categoria, true, false);
                if (in_array(strtolower($email), $r->suprimidos, true)) {
                    (new SupressaoService($this->ctx))->registrar($email, 'oci', 'todos', 'oci');
                    SupressaoService::registrarGlobal($this->ctx->master(), $email, 'oci', 'oci_submit', $this->ctx->escolaId);
                    $this->finalizar($id, 'suppressed', 'O provedor recusou: destinatário na lista de supressão da OCI.', $r->idProvedor);
                    return 'suppressed';
                }
                $this->finalizar($id, 'accepted', null, $r->idProvedor);
                $servico->evento($id, 'accepted', 'transporte', $r->idProvedor ? 'id ' . $r->idProvedor : null);
                return 'accepted';
            case ResultadoTransporte::INCERTO:
                $this->quota->confirmar($this->ctx->escolaId, $categoria, false, false);
                $this->finalizar($id, 'unknown', $r->mensagem);
                $servico->evento($id, 'unknown', 'transporte', $r->mensagem);
                return 'unknown';
            case ResultadoTransporte::PERMANENTE:
                $this->quota->confirmar($this->ctx->escolaId, $categoria, false, true);
                $this->ctx->tenant->prepare('UPDATE educamail_mensagens SET tentativas = tentativas + 1 WHERE id = :id')->execute([':id' => $id]);
                $this->finalizar($id, 'failed', $r->mensagem);
                $servico->evento($id, 'failed', 'transporte', $r->mensagem);
                return 'failed';
            default:
                $this->quota->confirmar($this->ctx->escolaId, $categoria, false, true);
                $tentativas++;
                if ($tentativas >= $max) {
                    $this->ctx->tenant->prepare("UPDATE educamail_mensagens SET estado = 'failed', na_dlq = 1, tentativas = :t, fase = NULL, bloqueado_ate = NULL, bloqueado_por = NULL, erro_sanitizado = :e WHERE id = :id")
                        ->execute([':t' => $tentativas, ':e' => $r->mensagem, ':id' => $id]);
                    $this->sincronizarDestinatarios($id);
                    $servico->evento($id, 'failed', 'transporte', 'DLQ após ' . $tentativas . ' tentativas: ' . $r->mensagem);
                    return 'failed';
                }
                $espera = max($r->esperaSegundos, self::espera($tentativas));
                $this->ctx->tenant->prepare("UPDATE educamail_mensagens SET estado = 'deferred', tentativas = :t, disponivel_em = DATE_ADD(NOW(), INTERVAL :s SECOND),
                        fase = NULL, bloqueado_ate = NULL, bloqueado_por = NULL, erro_sanitizado = :e WHERE id = :id")
                    ->execute([':t' => $tentativas, ':s' => $espera, ':e' => $r->mensagem, ':id' => $id]);
                $this->sincronizarDestinatarios($id);
                $servico->evento($id, 'deferred', 'transporte', $r->mensagem);
                return 'deferred';
        }
    }

    public static function espera(int $tentativa): int
    {
        $base = self::BACKOFF[min(count(self::BACKOFF), max(1, $tentativa)) - 1];
        return $base + random_int(0, (int) ($base / 5));
    }

    /** Message-ID verificável: identifica escola e mensagem nos logs da OCI sem consultar nada. */
    public static function messageId(int $escolaId, int $mensagemId, string $dominio): string
    {
        $base = 'em-' . $escolaId . '-' . $mensagemId;
        return $base . '-' . substr(hash_hmac('sha256', $base, Cofre::chaveHmac('message-id')), 0, 12) . '@' . strtolower($dominio);
    }

    /** @return array{escola:int,mensagem:int}|null */
    public static function lerMessageId(string $messageId): ?array
    {
        $messageId = trim($messageId, " <>\t");
        if (!preg_match('/^em-(\d{1,10})-(\d{1,19})-([0-9a-f]{12})@[a-z0-9.-]+$/Di', $messageId, $m)) {
            return null;
        }
        $base = 'em-' . $m[1] . '-' . $m[2];
        if (!hash_equals(substr(hash_hmac('sha256', $base, Cofre::chaveHmac('message-id')), 0, 12), strtolower($m[3]))) {
            return null;
        }
        return ['escola' => (int) $m[1], 'mensagem' => (int) $m[2]];
    }

    /** Reprocessamento manual (DLQ/falha/unknown). unknown exige ciência do risco de duplicidade. */
    public function reprocessar(int $id, ?int $usuarioId, bool $aceitaDuplicidade = false): void
    {
        $m = $this->linha($id) ?? throw new \InvalidArgumentException('Mensagem não encontrada.');
        if (!in_array($m['estado'], ['failed', 'unknown', 'deferred'], true)) {
            throw new \InvalidArgumentException('Só mensagens com falha, adiadas ou com resultado incerto podem ser reprocessadas.');
        }
        if ($m['estado'] === 'unknown' && !$aceitaDuplicidade) {
            throw new \InvalidArgumentException('O resultado é incerto: confirme que aceita o risco de o destinatário receber duas vezes.');
        }
        if ($m['expira_em'] && strtotime((string) $m['expira_em']) < time()) {
            throw new \InvalidArgumentException('Mensagem expirada (ex.: código de acesso) não pode ser reenviada.');
        }
        if (!empty($m['campanha_id'])) {
            $st = $this->ctx->tenant->prepare('SELECT estado FROM educamail_campanhas WHERE id = :c');
            $st->execute([':c' => (int) $m['campanha_id']]);
            if ($st->fetchColumn() !== 'enviando') {
                throw new \InvalidArgumentException('A campanha desta mensagem não está em envio (pausada, cancelada ou concluída).');
            }
        }
        if ((new SupressaoService($this->ctx))->motivo((string) ($this->destinatario($id)['email'] ?? ''), (string) $m['categoria'])) {
            throw new \InvalidArgumentException('Destinatário suprimido.');
        }
        $this->ctx->tenant->prepare("UPDATE educamail_mensagens SET estado = 'queued', na_dlq = 0, tentativas = 0, disponivel_em = NOW(), erro_sanitizado = NULL, fase = NULL WHERE id = :id")
            ->execute([':id' => $id]);
        $this->sincronizarDestinatarios($id);
        (new EducaMailService($this->ctx))->evento($id, 'queued', 'manual', 'Reprocessada por usuário ' . (int) $usuarioId);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'mensagem_reprocessada', '#' . $id . ' (' . $m['estado'] . ')');
    }

    public function cancelar(int $id, ?int $usuarioId): void
    {
        $st = $this->ctx->tenant->prepare("UPDATE educamail_mensagens SET estado = 'cancelled', erro_sanitizado = 'Cancelada manualmente.' WHERE id = :id AND estado IN ('queued', 'deferred')");
        $st->execute([':id' => $id]);
        if ($st->rowCount() !== 1) {
            throw new \InvalidArgumentException('Só mensagens na fila ou adiadas podem ser canceladas.');
        }
        $this->sincronizarDestinatarios($id);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'mensagem_cancelada', '#' . $id);
    }

    private function institucionalDisponivel(): bool
    {
        $p = $this->cfgMaster->provedor();
        return ($p['estado'] ?? '') === 'ativo' && !empty($p['remetente_institucional']);
    }

    private function adiar(int $id, int $segundos, string $motivo): string
    {
        $this->ctx->tenant->prepare("UPDATE educamail_mensagens SET estado = 'deferred', disponivel_em = DATE_ADD(NOW(), INTERVAL :s SECOND), fase = NULL,
                bloqueado_ate = NULL, bloqueado_por = NULL, erro_sanitizado = :e WHERE id = :id")
            ->execute([':s' => $segundos, ':e' => Sanitizador::erro($motivo), ':id' => $id]);
        $this->sincronizarDestinatarios($id);
        return 'deferred';
    }

    private function finalizar(int $id, string $estado, ?string $erro, ?string $idProvedor = null): string
    {
        $this->ctx->tenant->prepare('UPDATE educamail_mensagens SET estado = :s, erro_sanitizado = :e, id_provedor = COALESCE(:p, id_provedor), fase = NULL,
                bloqueado_ate = NULL, bloqueado_por = NULL WHERE id = :id')
            ->execute([':s' => $estado, ':e' => $erro !== null ? Sanitizador::erro($erro) : null, ':p' => $idProvedor, ':id' => $id]);
        $this->sincronizarDestinatarios($id);
        if (in_array($estado, ['failed', 'suppressed'], true)) {
            (new EducaMailService($this->ctx))->evento($id, $estado, 'educamail', $erro);
        }
        return $estado;
    }

    private function sincronizarDestinatarios(?int $id = null): void
    {
        $sql = 'UPDATE educamail_destinatarios d JOIN educamail_mensagens m ON m.id = d.mensagem_id SET d.estado = m.estado, d.erro_sanitizado = m.erro_sanitizado WHERE d.estado <> m.estado';
        if ($id !== null) {
            $this->ctx->tenant->prepare($sql . ' AND m.id = :id')->execute([':id' => $id]);
        } else {
            $this->ctx->tenant->exec($sql);
        }
    }

    private function linha(int $id): ?array
    {
        $st = $this->ctx->tenant->prepare('SELECT * FROM educamail_mensagens WHERE id = :id');
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    private function destinatario(int $id): ?array
    {
        $st = $this->ctx->tenant->prepare('SELECT email, nome FROM educamail_destinatarios WHERE mensagem_id = :id ORDER BY id LIMIT 1');
        $st->execute([':id' => $id]);
        return $st->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array{caminho:string,nome:string,mime:string}>|null */
    private function anexos(int $id): ?array
    {
        $st = $this->ctx->tenant->prepare('SELECT nome, mime, caminho_relativo, sha256 FROM educamail_anexos WHERE mensagem_id = :id');
        $st->execute([':id' => $id]);
        $base = realpath(EducaMailService::diretorioAnexos());
        $saida = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $caminho = $base ? realpath($base . '/' . $a['caminho_relativo']) : false;
            if ($caminho === false || !str_starts_with($caminho, $base . DIRECTORY_SEPARATOR) || hash_file('sha256', $caminho) !== $a['sha256']) {
                return null;
            }
            $saida[] = ['caminho' => $caminho, 'nome' => $a['nome'], 'mime' => $a['mime']];
        }
        return $saida;
    }
}
