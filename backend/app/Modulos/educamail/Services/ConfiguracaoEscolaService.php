<?php

namespace App\Modulos\EducaMail\Services;

use App\Modulos\EducaMail\Suporte\Catalogo;
use App\Modulos\EducaMail\Suporte\Cofre;
use App\Modulos\EducaMail\Suporte\DestinoSmtpSeguro;
use App\Modulos\EducaMail\Suporte\ResolvedorDns;
use App\Modulos\EducaMail\Suporte\ResolvedorDnsSistema;
use App\Modulos\EducaMail\Suporte\Sanitizador;
use App\Modulos\EducaMail\Suporte\ValidadorEmail;
use App\Modulos\EducaMail\Transporte\TransporteSmtp;
use InvalidArgumentException;
use PDO;

/**
 * Configuração de envio da escola (Configurações > Integrações > E-mail).
 * Estados: nao_configurado → pendente_dns/verificando → pronto_teste → ativo; erro e suspenso a qualquer momento.
 */
final class ConfiguracaoEscolaService
{
    private ResolvedorDns $dns;

    public function __construct(private Contexto $ctx, ?ResolvedorDns $dns = null)
    {
        $this->dns = $dns ?? new ResolvedorDnsSistema();
    }

    public function config(): array
    {
        $linha = $this->ctx->tenant->query('SELECT * FROM educamail_config WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        if (!$linha) {
            $this->ctx->tenant->exec('INSERT IGNORE INTO educamail_config (id) VALUES (1)');
            $linha = $this->ctx->tenant->query('SELECT * FROM educamail_config WHERE id = 1')->fetch(PDO::FETCH_ASSOC);
        }
        return $linha;
    }

    /** Estado efetivo, já considerando habilitação e suspensão pelo Master. */
    public function estadoEfetivo(?array $config = null, ?array $controle = null): string
    {
        $config ??= $this->config();
        $controle ??= (new ControleEscolaService($this->ctx->master()))->obter($this->ctx->escolaId);
        if ((int) $controle['suspenso'] === 1) {
            return 'suspenso';
        }
        return (string) $config['estado'];
    }

    public function ativo(): bool
    {
        $controle = (new ControleEscolaService($this->ctx->master()))->obter($this->ctx->escolaId);
        return (int) $controle['habilitado'] === 1 && $this->estadoEfetivo(null, $controle) === 'ativo';
    }

    /** @return array<string,array{departamento:string,herdar_geral:int,email:?string,nome:?string,reply_to:?string}> */
    public function remetentes(): array
    {
        $out = [];
        foreach ($this->ctx->tenant->query('SELECT * FROM educamail_remetentes')->fetchAll(PDO::FETCH_ASSOC) as $l) {
            $out[$l['departamento']] = $l;
        }
        foreach (array_keys(Catalogo::DEPARTAMENTOS) as $d) {
            $out[$d] ??= ['departamento' => $d, 'herdar_geral' => $d === 'geral' ? 0 : 1, 'email' => null, 'nome' => null, 'reply_to' => null];
        }
        return $out;
    }

    /**
     * Remetente efetivo de um departamento na modalidade atual.
     * @return array{email:string,nome:string,reply_to:?string}
     */
    public function remetente(string $departamento): array
    {
        $departamento = Catalogo::departamento($departamento);
        $config = $this->config();
        $todos = $this->remetentes();
        $geral = $todos['geral'];
        $proprio = $todos[$departamento];
        $usar = ((int) $proprio['herdar_geral'] === 1 || $departamento === 'geral') ? $geral : $proprio;
        $nomeEscola = (new ControleEscolaService($this->ctx->master()))->nomeEscola($this->ctx->escolaId);
        $nome = trim((string) ($usar['nome'] ?? '')) ?: $nomeEscola;
        $replyTo = $proprio['reply_to'] ?: ($geral['reply_to'] ?: null);

        if ($config['modalidade'] === 'compartilhado') {
            $email = $this->enderecoCompartilhado();
            if ($departamento !== 'geral' && (int) $proprio['herdar_geral'] === 1) {
                $nome = $nomeEscola . ' · ' . Catalogo::DEPARTAMENTOS[$departamento];
            }
            return ['email' => $email, 'nome' => $nome, 'reply_to' => $replyTo];
        }
        $email = (string) ($usar['email'] ?? '');
        if ($email === '') {
            throw new InvalidArgumentException('Remetente geral não configurado.');
        }
        return ['email' => $email, 'nome' => $nome, 'reply_to' => $replyTo];
    }

    /** Dados da tela de configuração: estado, disponibilidade das modalidades, DNS e consumo do dia. */
    public function painel(): array
    {
        $config = $this->config();
        $master = $this->ctx->master();
        $controle = (new ControleEscolaService($master))->obter($this->ctx->escolaId);
        $cfgMaster = new ConfiguracaoMasterService($master);
        $provedor = $cfgMaster->provedor();
        $dominios = DominioService::criar($master, $this->dns);
        $compartilhado = (string) ($provedor['dominio_compartilhado'] ?? '');
        $linhaCompartilhado = $compartilhado !== '' ? $dominios->porNome($compartilhado) : null;
        $dominioProprio = null;
        $registros = [];
        if ($config['modalidade'] === 'dominio_proprio' && $config['dominio']) {
            $dominioProprio = $dominios->porNome((string) $config['dominio']);
            if ($dominioProprio && (int) $dominioProprio['escola_id'] === $this->ctx->escolaId) {
                $registros = $dominios->registrosDns((int) $dominioProprio['id']);
            } else {
                $dominioProprio = null;
            }
        }
        try {
            $endereco = $config['modalidade'] === 'compartilhado' ? $this->enderecoCompartilhado() : null;
        } catch (InvalidArgumentException) {
            $endereco = null;
        }
        $ociAtiva = $cfgMaster->ativo();
        return [
            'config' => $config,
            'estado' => $this->estadoEfetivo($config, $controle),
            'controle' => $controle,
            'oci_ativa' => $ociAtiva,
            'compartilhado_disponivel' => $ociAtiva && $linhaCompartilhado && in_array($linhaCompartilhado['estado'], ['ativo', 'pronto_teste'], true),
            'dominio_compartilhado' => $compartilhado,
            'endereco_compartilhado' => $endereco,
            'dominio_proprio' => $dominioProprio,
            'registros_dns' => $registros,
            'remetentes' => $this->remetentes(),
            'uso' => (new QuotaService($master))->usoDoDia($this->ctx->escolaId),
        ];
    }

    public function enderecoCompartilhado(): string
    {
        $st = $this->ctx->master()->prepare("SELECT email FROM educamail_enderecos_reservados WHERE escola_id = :e AND departamento = 'geral'");
        $st->execute([':e' => $this->ctx->escolaId]);
        $email = $st->fetchColumn();
        if (!$email) {
            throw new InvalidArgumentException('Endereço compartilhado ainda não reservado.');
        }
        return (string) $email;
    }

    public function configurarCompartilhado(string $slug, ?int $usuarioId): array
    {
        $this->exigirHabilitado();
        $provedor = (new ConfiguracaoMasterService($this->ctx->master()))->provedor();
        $dominio = (string) ($provedor['dominio_compartilhado'] ?? '');
        if ($dominio === '' || ($provedor['estado'] ?? '') !== 'ativo') {
            throw new InvalidArgumentException('O domínio compartilhado do EducaMail ainda não foi habilitado pela plataforma.');
        }
        $dominios = DominioService::criar($this->ctx->master(), $this->dns);
        $linhaDominio = $dominios->porNome($dominio);
        if (!$linhaDominio || !in_array($linhaDominio['estado'], ['ativo', 'pronto_teste'], true)) {
            throw new InvalidArgumentException('O domínio compartilhado ainda não está verificado.');
        }
        $slug = strtolower(trim($slug));
        if (!ValidadorEmail::slug($slug) || in_array($slug, ['postmaster', 'abuse', 'admin', 'root', 'noreply', 'no-reply', 'suporte', 'educatudo', 'mailer-daemon', 'hostmaster', 'webmaster', 'security'], true)) {
            throw new InvalidArgumentException('Endereço inválido ou reservado. Use letras minúsculas, números, ponto e hífen.');
        }
        $email = $slug . '@' . $dominio;
        $master = $this->ctx->master();
        $st = $master->prepare('SELECT escola_id FROM educamail_enderecos_reservados WHERE email = :m');
        $st->execute([':m' => $email]);
        $dono = $st->fetchColumn();
        if ($dono !== false && (int) $dono !== $this->ctx->escolaId) {
            throw new InvalidArgumentException('Este endereço já está em uso por outra escola.');
        }
        $master->beginTransaction();
        try {
            $master->prepare("DELETE FROM educamail_enderecos_reservados WHERE escola_id = :e AND departamento = 'geral' AND email <> :m")->execute([':e' => $this->ctx->escolaId, ':m' => $email]);
            $master->prepare("INSERT IGNORE INTO educamail_enderecos_reservados (escola_id, slug, email, departamento) VALUES (:e, :s, :m, 'geral')")
                ->execute([':e' => $this->ctx->escolaId, ':s' => $slug, ':m' => $email]);
            $master->prepare('UPDATE educamail_escolas SET slug = :s WHERE escola_id = :e')->execute([':s' => $slug, ':e' => $this->ctx->escolaId]);
            $master->commit();
        } catch (\PDOException $e) {
            $master->rollBack();
            if ($e->getCode() === '23000') {
                throw new InvalidArgumentException('Este endereço já está em uso por outra escola.');
            }
            throw $e;
        }
        $sender = $dominios->garantirRemetente($email, (int) $linhaDominio['id'], $this->ctx->escolaId);
        $estado = $sender['ok'] ? 'pronto_teste' : 'verificando';
        $this->gravar(['modalidade' => 'compartilhado', 'estado' => $estado, 'dominio' => $dominio, 'erro_sanitizado' => $sender['ok'] ? null : $sender['mensagem']], $usuarioId);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'modalidade_compartilhado', $email);
        return ['ok' => true, 'estado' => $estado, 'mensagem' => $sender['ok'] ? 'Endereço reservado: ' . $email . '. Faça o envio de teste.' : 'Endereço reservado: ' . $email . '. Aguardando a OCI aprovar o remetente.'];
    }

    public function configurarDominioProprio(string $dominio, ?int $usuarioId): array
    {
        $this->exigirHabilitado();
        $cfgMaster = new ConfiguracaoMasterService($this->ctx->master());
        if (!$cfgMaster->ativo()) {
            throw new InvalidArgumentException('A integração OCI da plataforma ainda não está ativa. Fale com o suporte.');
        }
        $dominio = strtolower(trim($dominio));
        $provedor = $cfgMaster->provedor();
        if (in_array($dominio, array_filter([$provedor['dominio_compartilhado'] ?? null, $provedor['dominio_marketing'] ?? null]), true)) {
            throw new InvalidArgumentException('Esse domínio pertence à plataforma.');
        }
        $servico = DominioService::criar($this->ctx->master(), $this->dns);
        $id = $servico->registrar($dominio, $this->ctx->escolaId, 'proprio');
        $resultado = $servico->provisionar($id);
        $this->gravar(['modalidade' => 'dominio_proprio', 'estado' => $resultado['ok'] ? 'pendente_dns' : 'erro', 'dominio' => $dominio, 'erro_sanitizado' => $resultado['ok'] ? null : $resultado['mensagem']], $usuarioId);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'modalidade_dominio_proprio', $dominio);
        return $resultado;
    }

    public function verificarDominio(?int $usuarioId): array
    {
        $config = $this->config();
        if ($config['modalidade'] !== 'dominio_proprio' || !$config['dominio']) {
            throw new InvalidArgumentException('Nenhum domínio próprio em configuração.');
        }
        $servico = DominioService::criar($this->ctx->master(), $this->dns);
        $linha = $servico->porNome((string) $config['dominio']);
        if (!$linha || (int) $linha['escola_id'] !== $this->ctx->escolaId) {
            throw new InvalidArgumentException('Domínio não encontrado.');
        }
        $r = $servico->verificar((int) $linha['id']);
        $novo = $config['estado'];
        if ($r['pronto']) {
            $novo = $config['estado'] === 'ativo' ? 'ativo' : 'pronto_teste';
            $geral = $this->remetentes()['geral']['email'] ?? null;
            if ($geral) {
                $sender = $servico->garantirRemetente((string) $geral, (int) $linha['id'], $this->ctx->escolaId);
                if (!$sender['ok']) {
                    $novo = 'verificando';
                }
            } else {
                $novo = 'verificando';
            }
        } elseif ($config['estado'] !== 'ativo') {
            $novo = 'pendente_dns';
        }
        $this->gravar(['estado' => $novo], $usuarioId);
        return $r + ['estado_config' => $novo];
    }

    /** Cron: avança "pendente DNS"/"verificando" sem ação humana. Devolve o novo estado ou null se nada mudou. */
    public function reconciliar(): ?string
    {
        $config = $this->config();
        $estado = (string) $config['estado'];
        if (!in_array($estado, ['pendente_dns', 'verificando'], true)) {
            return null;
        }
        if ($config['modalidade'] === 'dominio_proprio' && $config['dominio']) {
            $novo = $this->verificarDominio(null)['estado_config'];
            return $novo !== $estado ? $novo : null;
        }
        if ($config['modalidade'] === 'compartilhado' && $config['dominio']) {
            $geral = $this->remetentes()['geral']['email'] ?? null;
            $dominio = DominioService::criar($this->ctx->master(), $this->dns);
            $linha = $dominio->porNome((string) $config['dominio']);
            if ($geral && $linha && $dominio->garantirRemetente((string) $geral, (int) $linha['id'], $this->ctx->escolaId)['ok']) {
                $this->gravar(['estado' => 'pronto_teste', 'erro_sanitizado' => null], null);
                return 'pronto_teste';
            }
        }
        return null;
    }

    public function configurarSmtp(array $d, ?int $usuarioId): array
    {
        $this->exigirHabilitado();
        $host = strtolower(trim((string) ($d['smtp_host'] ?? '')));
        $porta = (int) ($d['smtp_porta'] ?? 587);
        $seguranca = ($d['smtp_seguranca'] ?? 'starttls') === 'ssl' ? 'ssl' : 'starttls';
        $usuario = trim((string) ($d['smtp_usuario'] ?? ''));
        $senha = (string) ($d['smtp_senha'] ?? '');
        (new DestinoSmtpSeguro($this->dns))->validar($host, $porta);
        if ($usuario === '' || mb_strlen($usuario) > 190 || ValidadorEmail::temControle($usuario)) {
            throw new InvalidArgumentException('Informe o usuário SMTP.');
        }
        $config = $this->config();
        $senhaCifrada = $senha !== '' ? Cofre::cifrar($senha) : $config['smtp_senha_cifrada'];
        if (!$senhaCifrada) {
            throw new InvalidArgumentException('Informe a senha SMTP.');
        }
        $this->gravar([
            'modalidade' => 'smtp_proprio', 'estado' => 'verificando', 'dominio' => null,
            'smtp_host' => $host, 'smtp_porta' => $porta, 'smtp_seguranca' => $seguranca, 'smtp_usuario' => $usuario, 'smtp_senha_cifrada' => $senhaCifrada,
        ], $usuarioId);
        $teste = $this->transporteSmtpProprio()->testarConexao();
        $estado = $teste === null ? 'pronto_teste' : 'erro';
        $this->gravar(['estado' => $estado, 'erro_sanitizado' => $teste === null ? null : Sanitizador::erro($teste)], $usuarioId);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'modalidade_smtp_proprio', $host . ':' . $porta . ($senha !== '' ? ' (senha alterada)' : ''));
        return ['ok' => $teste === null, 'estado' => $estado, 'mensagem' => $teste === null ? 'Conexão SMTP validada. Faça o envio de teste.' : Sanitizador::erro($teste)];
    }

    public function transporteSmtpProprio(): TransporteSmtp
    {
        $c = $this->config();
        if (!$c['smtp_host'] || !$c['smtp_senha_cifrada']) {
            throw new InvalidArgumentException('SMTP próprio não configurado.');
        }
        $destino = (new DestinoSmtpSeguro($this->dns))->validar((string) $c['smtp_host'], (int) $c['smtp_porta']);
        return new TransporteSmtp($destino['host'], $destino['porta'], (string) $c['smtp_seguranca'], (string) $c['smtp_usuario'], Cofre::decifrar((string) $c['smtp_senha_cifrada']), 'smtp_proprio', $destino['ip']);
    }

    public function salvarRemetentes(array $dados, ?int $usuarioId): void
    {
        $config = $this->config();
        $dominio = $config['modalidade'] === 'dominio_proprio' ? (string) $config['dominio'] : null;
        $st = $this->ctx->tenant->prepare('INSERT INTO educamail_remetentes (departamento, herdar_geral, email, nome, reply_to) VALUES (:d, :h, :e, :n, :r)
                ON DUPLICATE KEY UPDATE herdar_geral = VALUES(herdar_geral), email = VALUES(email), nome = VALUES(nome), reply_to = VALUES(reply_to)');
        $novos = [];
        foreach (array_keys(Catalogo::DEPARTAMENTOS) as $dep) {
            $linha = $dados[$dep] ?? [];
            $herdar = $dep === 'geral' ? 0 : (!empty($linha['herdar_geral']) ? 1 : 0);
            $email = ValidadorEmail::normalizar((string) ($linha['email'] ?? ''));
            $nome = trim((string) ($linha['nome'] ?? ''));
            $reply = ValidadorEmail::normalizar((string) ($linha['reply_to'] ?? ''));
            $rotulo = Catalogo::DEPARTAMENTOS[$dep];
            if ($config['modalidade'] === 'compartilhado') {
                $email = '';
            } elseif (!$herdar && $email !== '' && !ValidadorEmail::endereco($email)) {
                throw new InvalidArgumentException($rotulo . ': e-mail do remetente inválido.');
            }
            if (!$herdar && $dominio && $email !== '' && !ValidadorEmail::pertenceAoDominio($email, $dominio)) {
                throw new InvalidArgumentException($rotulo . ': o remetente precisa ser @' . $dominio . '.');
            }
            if ($reply !== '' && !ValidadorEmail::endereco($reply)) {
                throw new InvalidArgumentException($rotulo . ': responder-para inválido.');
            }
            if (!ValidadorEmail::textoCabecalho($nome, 120)) {
                throw new InvalidArgumentException($rotulo . ': nome inválido.');
            }
            if ($dep === 'geral' && $config['modalidade'] !== 'compartilhado' && $config['modalidade'] !== null && $email === '') {
                throw new InvalidArgumentException('Informe o e-mail do remetente geral.');
            }
            $st->execute([':d' => $dep, ':h' => $herdar, ':e' => $herdar ? null : ($email ?: null), ':n' => $nome ?: null, ':r' => $reply ?: null]);
            if (!$herdar && $email !== '') {
                $novos[] = $email;
            }
        }
        if ($dominio) {
            $servico = DominioService::criar($this->ctx->master(), $this->dns);
            $linhaDominio = $servico->porNome($dominio);
            if ($linhaDominio && in_array($linhaDominio['estado'], ['pronto_teste', 'ativo'], true)) {
                foreach (array_unique($novos) as $email) {
                    $servico->garantirRemetente($email, (int) $linhaDominio['id'], $this->ctx->escolaId);
                }
            }
        }
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'remetentes_salvos', implode(', ', array_unique($novos)));
    }

    /** Ativa só depois de um teste aceito pelo provedor. */
    public function ativar(?int $usuarioId): void
    {
        $this->exigirHabilitado();
        $c = $this->config();
        if (!in_array($c['estado'], ['pronto_teste', 'ativo'], true) || (int) $c['ultimo_teste_ok'] !== 1) {
            throw new InvalidArgumentException('Faça um envio de teste com sucesso antes de ativar.');
        }
        $this->gravar(['estado' => 'ativo', 'ativado_em' => date('Y-m-d H:i:s')], $usuarioId);
        if ($c['modalidade'] === 'dominio_proprio' && $c['dominio']) {
            $servico = DominioService::criar($this->ctx->master(), $this->dns);
            $linha = $servico->porNome((string) $c['dominio']);
            if ($linha) {
                $servico->marcarAtivo((int) $linha['id']);
            }
        }
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'educamail_ativado', (string) $c['modalidade']);
    }

    /**
     * Volta ao legado: campanhas em andamento são pausadas e o worker esvazia o que já estava na fila
     * (FilaService aceita pronto_teste com ativado_em), sem envio duplo.
     */
    public function desativar(?int $usuarioId): void
    {
        $campanhas = new CampanhaService($this->ctx);
        $ids = $this->ctx->tenant->query("SELECT id FROM educamail_campanhas WHERE estado IN ('agendada', 'enviando')")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $campanhas->pausar((int) $id, $usuarioId);
        }
        $this->gravar(['estado' => 'pronto_teste'], $usuarioId);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'educamail_desativado');
    }

    public function registrarTeste(bool $ok, string $mensagem, ?int $usuarioId): void
    {
        $this->ctx->tenant->prepare('UPDATE educamail_config SET ultimo_teste_em = NOW(), ultimo_teste_ok = :ok, ultimo_teste_mensagem = :m WHERE id = 1')
            ->execute([':ok' => $ok ? 1 : 0, ':m' => Sanitizador::erro($mensagem)]);
        AuditoriaService::escola($this->ctx->tenant, $usuarioId, 'teste_envio', ($ok ? 'ok: ' : 'falha: ') . $mensagem);
    }

    /** @param array<string,mixed> $campos */
    private function gravar(array $campos, ?int $usuarioId): void
    {
        $permitidos = ['modalidade', 'estado', 'dominio', 'smtp_host', 'smtp_porta', 'smtp_seguranca', 'smtp_usuario', 'smtp_senha_cifrada', 'ativado_em', 'erro_sanitizado'];
        $sets = ['atualizado_por = :u', 'versao = versao + 1'];
        $params = [':u' => $usuarioId];
        if (isset($campos['modalidade']) || isset($campos['smtp_host']) || isset($campos['dominio'])) {
            $sets[] = 'ultimo_teste_ok = NULL';
        }
        foreach ($campos as $c => $v) {
            if (in_array($c, $permitidos, true)) {
                $sets[] = $c . ' = :' . $c;
                $params[':' . $c] = $v;
            }
        }
        $this->config();
        $this->ctx->tenant->prepare('UPDATE educamail_config SET ' . implode(', ', $sets) . ' WHERE id = 1')->execute($params);
        $c = $this->config();
        $url = defined('URL') ? rtrim((string) URL, '/') : null;
        (new ControleEscolaService($this->ctx->master()))->sincronizar($this->ctx->escolaId, $c['modalidade'], (string) $c['estado'], $url && preg_match('#^https?://#', $url) ? $url : null);
    }

    private function exigirHabilitado(): void
    {
        $controle = (new ControleEscolaService($this->ctx->master()))->obter($this->ctx->escolaId);
        if ((int) $controle['habilitado'] !== 1) {
            throw new InvalidArgumentException('O EducaMail ainda não foi liberado para esta escola pela plataforma.');
        }
        if ((int) $controle['suspenso'] === 1) {
            throw new InvalidArgumentException('O EducaMail está suspenso para esta escola: ' . ($controle['motivo_suspensao'] ?? ''));
        }
    }
}
