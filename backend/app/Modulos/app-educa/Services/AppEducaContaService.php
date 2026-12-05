<?php

namespace App\Modulos\AppEduca\Services;

use App\Modulos\AppEduca\Models\AppEducaCodigoVerificacaoModel;
use App\Modulos\AppEduca\Models\AppEducaContaModel;
use App\Modulos\AppEduca\Models\AppEducaLgpdModel;

/**
 * Conta global do responsável: cadastro, login, verificação de e-mail e recuperação de senha.
 *
 * Regras: CPF nunca entra na conta global; nenhuma fusão automática por CPF/e-mail/telefone com
 * responsáveis das escolas (o vínculo é um ato explícito, em AppEducaVinculoService).
 * Respostas de cadastro/recuperação são genéricas para não revelar se um e-mail existe.
 */
class AppEducaContaService
{
    private const CODIGO_VALIDADE_MIN = 15;
    private const CODIGO_MAX_TENTATIVAS = 5;
    private const REENVIO_SEGUNDOS = 60;
    private const LOGIN_FALHAS_BLOQUEIO = 5;
    private const LOGIN_BLOQUEIO_SEGUNDOS = 900;

    private AppEducaContaModel $contas;
    private AppEducaCodigoVerificacaoModel $codigos;
    private AppEducaLgpdModel $lgpdModel;
    private AppEducaSessaoService $sessoes;
    private AppEducaAuditoriaService $auditoria;
    private AppEducaLimiteTaxaService $limite;
    private AppEducaConfigService $config;
    private AppEducaEmailService $email;

    public function __construct(
        ?AppEducaContaModel $contas = null,
        ?AppEducaCodigoVerificacaoModel $codigos = null,
        ?AppEducaSessaoService $sessoes = null,
        ?AppEducaAuditoriaService $auditoria = null,
        ?AppEducaLimiteTaxaService $limite = null,
        ?AppEducaConfigService $config = null,
        ?AppEducaEmailService $email = null,
        ?AppEducaLgpdModel $lgpdModel = null
    ) {
        $this->contas = $contas ?? new AppEducaContaModel();
        $this->codigos = $codigos ?? new AppEducaCodigoVerificacaoModel();
        $this->sessoes = $sessoes ?? new AppEducaSessaoService();
        $this->auditoria = $auditoria ?? new AppEducaAuditoriaService();
        $this->limite = $limite ?? new AppEducaLimiteTaxaService();
        $this->config = $config ?? new AppEducaConfigService();
        $this->email = $email ?? new AppEducaEmailService();
        $this->lgpdModel = $lgpdModel ?? new AppEducaLgpdModel();
    }

    /** Exigir e-mail verificado para vincular escolas. Desligado por padrão: o app ainda não tem tela de código. */
    public static function verificacaoEmailObrigatoria(): bool
    {
        $valor = strtolower(trim((string) env('APP_EDUCA_EXIGIR_VERIFICACAO_EMAIL', '0')));
        return in_array($valor, ['1', 'true', 'on', 'sim'], true);
    }

    /**
     * @param array<string, mixed> $entrada name, email, password, password_confirmation?, phone?, accepted_terms
     * @param array{device_id?:string,platform?:string,app_version?:string} $dispositivo
     * @return array<string, mixed> tokens + user, ou apenas verification_pending quando a verificação é obrigatória
     */
    public function registrar(array $entrada, array $dispositivo = []): array
    {
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('registro_ip', $ip, 5, 3600);

        if (!$this->config->appAtivo() || !$this->config->cadastroAberto()) {
            throw new AppEducaExcecao('registration_closed', 'Cadastro indisponível no momento.', 403);
        }

        $nome = trim(strip_tags((string) ($entrada['name'] ?? $entrada['nome'] ?? '')));
        $email = self::normalizarEmail((string) ($entrada['email'] ?? ''));
        $senha = (string) ($entrada['password'] ?? $entrada['senha'] ?? '');
        $confirmacao = $entrada['password_confirmation'] ?? $entrada['senha_confirmacao'] ?? null;
        $telefone = preg_replace('/\D+/', '', (string) ($entrada['phone'] ?? $entrada['telefone'] ?? ''));
        $aceite = $entrada['accepted_terms'] ?? $entrada['aceite_termos'] ?? false;

        $erros = [];
        if (mb_strlen($nome) < 3 || mb_strlen($nome) > 255) {
            $erros['name'] = 'Informe o nome completo.';
        }
        if ($email === null) {
            $erros['email'] = 'Informe um e-mail válido.';
        }
        if (($mensagemSenha = self::validarSenha($senha)) !== null) {
            $erros['password'] = $mensagemSenha;
        } elseif ($confirmacao !== null && !hash_equals($senha, (string) $confirmacao)) {
            $erros['password_confirmation'] = 'A confirmação da senha não confere.';
        }
        if ($telefone !== '' && (strlen($telefone) < 10 || strlen($telefone) > 13)) {
            $erros['phone'] = 'Telefone inválido.';
        }
        if ($aceite !== true && $aceite !== 1 && $aceite !== '1' && $aceite !== 'true') {
            $erros['accepted_terms'] = 'É necessário aceitar os termos de uso e a política de privacidade.';
        }
        if ($erros !== []) {
            throw new AppEducaExcecao('validation_error', 'Dados inválidos.', 422, $erros);
        }

        $obrigatoria = self::verificacaoEmailObrigatoria();
        $existente = $this->contas->buscarPorEmail((string) $email);
        if ($existente !== null) {
            $this->auditoria->registrar('registro_email_existente', ['conta_id' => (int) $existente['id']]);
            if (!$obrigatoria) {
                // Sem verificação o app precisa de tokens na resposta: não dá para ser genérico aqui.
                // A enumeração é limitada pelo rate limit por IP (5/h).
                throw new AppEducaExcecao('email_already_registered', 'Este e-mail já tem cadastro. Entre ou recupere a senha.', 409);
            }
            if ($existente['email_verificado_em'] === null && $existente['status'] === 'ativa') {
                $this->emitirCodigo($existente, 'verificar_email');
            }
            return ['verification_pending' => true];
        }

        $id = $this->contas->criar($nome, (string) $email, $telefone !== '' ? $telefone : null, password_hash($senha, PASSWORD_DEFAULT));
        $conta = $this->contas->buscarPorId($id);
        if ($conta === null) {
            throw new \RuntimeException('Falha ao criar conta.');
        }
        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : null;
        $this->lgpdModel->registrarConsentimento($id, 'termos_uso', $this->config->versaoTermos(), true, AppEducaLimiteTaxaService::ipCliente(), $ua);
        $this->lgpdModel->registrarConsentimento($id, 'politica_privacidade', $this->config->versaoPrivacidade(), true, AppEducaLimiteTaxaService::ipCliente(), $ua);
        $this->auditoria->registrar('conta_criada', ['conta_id' => $id]);
        $this->emitirCodigo($conta, 'verificar_email');

        if ($obrigatoria) {
            return ['verification_pending' => true];
        }
        $tokens = $this->sessoes->emitir($conta, $dispositivo);
        $this->contas->registrarLoginOk($id);
        return $tokens + ['user' => $this->serializar($conta)];
    }

    /**
     * @param array{device_id?:string,platform?:string,app_version?:string} $dispositivo
     * @return array<string, mixed> tokens + user
     */
    public function login(string $email, string $senha, array $dispositivo = []): array
    {
        $emailNorm = self::normalizarEmail($email);
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('login_ip', $ip, 30, 300);
        if ($emailNorm === null || $senha === '') {
            throw new AppEducaExcecao('validation_error', 'E-mail e senha são obrigatórios.', 422, ['email' => $emailNorm === null ? 'Informe um e-mail válido.' : null, 'password' => $senha === '' ? 'Informe a senha.' : null]);
        }
        $this->limite->exigir('login_email', $emailNorm . '|' . $ip, 5, 300);

        $conta = $this->contas->buscarPorEmail($emailNorm);
        if ($conta === null) {
            // Gasta o mesmo tempo de uma verificação real (anti-enumeração por timing).
            password_verify($senha, '$2y$12$SJWVLtEeIOqHPR3rU0bVJ.d5iJCdCAGjs0OXUwlL5rzEbsmLT/2lK');
            throw new AppEducaExcecao('invalid_credentials', 'E-mail ou senha inválidos.', 401);
        }
        if ($conta['status'] === 'excluida') {
            throw new AppEducaExcecao('invalid_credentials', 'E-mail ou senha inválidos.', 401);
        }
        if ($conta['bloqueada_ate'] !== null && strtotime((string) $conta['bloqueada_ate']) > time()) {
            throw new AppEducaExcecao('account_locked', 'Conta temporariamente bloqueada por tentativas inválidas.', 429, [
                'retry_after' => max(1, strtotime((string) $conta['bloqueada_ate']) - time()),
            ]);
        }
        if (!password_verify($senha, (string) $conta['senha_hash'])) {
            $this->contas->registrarFalhaLogin((int) $conta['id'], self::LOGIN_FALHAS_BLOQUEIO, self::LOGIN_BLOQUEIO_SEGUNDOS);
            $this->auditoria->registrar('login_falhou', ['conta_id' => (int) $conta['id']]);
            throw new AppEducaExcecao('invalid_credentials', 'E-mail ou senha inválidos.', 401);
        }
        if ($conta['status'] === 'suspensa') {
            throw new AppEducaExcecao('account_suspended', 'Conta suspensa. Entre em contato com o suporte.', 403);
        }

        if (password_needs_rehash((string) $conta['senha_hash'], PASSWORD_DEFAULT)) {
            $this->contas->atualizarSenha((int) $conta['id'], password_hash($senha, PASSWORD_DEFAULT));
        }
        $this->contas->registrarLoginOk((int) $conta['id']);
        $this->limite->limpar('login_email', $emailNorm . '|' . $ip);
        $tokens = $this->sessoes->emitir($conta, $dispositivo);
        $this->auditoria->registrar('login_ok', ['conta_id' => (int) $conta['id']]);

        return $tokens + ['user' => $this->serializar($conta)];
    }

    public function verificarEmail(string $email, string $codigo): void
    {
        $emailNorm = self::normalizarEmail($email);
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('verificar_ip', $ip, 30, 900);
        if ($emailNorm === null) {
            throw $this->codigoInvalido();
        }
        $this->limite->exigir('verificar_email', $emailNorm, 10, 900);
        $conta = $this->contas->buscarPorEmail($emailNorm);
        if ($conta === null || $conta['status'] !== 'ativa') {
            throw $this->codigoInvalido();
        }
        $this->conferirCodigo($conta, 'verificar_email', $codigo);
        $this->contas->marcarEmailVerificado((int) $conta['id']);
        $this->auditoria->registrar('email_verificado', ['conta_id' => (int) $conta['id']]);
    }

    /** Resposta sempre genérica (202), exista ou não a conta. */
    public function reenviarVerificacao(string $email): void
    {
        $emailNorm = self::normalizarEmail($email);
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('reenvio_ip', $ip, 10, 3600);
        if ($emailNorm === null) {
            return;
        }
        $this->limite->exigir('reenvio_email', $emailNorm, 3, 900);
        $conta = $this->contas->buscarPorEmail($emailNorm);
        if ($conta !== null && $conta['status'] === 'ativa' && $conta['email_verificado_em'] === null) {
            $this->emitirCodigo($conta, 'verificar_email');
        }
    }

    /** Resposta sempre genérica (202), exista ou não a conta. */
    public function solicitarRecuperacao(string $email): void
    {
        $emailNorm = self::normalizarEmail($email);
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('recuperar_ip', $ip, 10, 3600);
        if ($emailNorm === null) {
            return;
        }
        $this->limite->exigir('recuperar_email', $emailNorm, 3, 900);
        $conta = $this->contas->buscarPorEmail($emailNorm);
        if ($conta !== null && in_array($conta['status'], ['ativa', 'exclusao_pendente'], true)) {
            $this->emitirCodigo($conta, 'recuperar_senha');
            $this->auditoria->registrar('recuperacao_solicitada', ['conta_id' => (int) $conta['id']]);
        }
    }

    public function redefinirSenha(string $email, string $codigo, string $novaSenha): void
    {
        $emailNorm = self::normalizarEmail($email);
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('redefinir_ip', $ip, 20, 900);
        if ($emailNorm === null) {
            throw $this->codigoInvalido();
        }
        $this->limite->exigir('redefinir_email', $emailNorm, 10, 900);
        if (($mensagem = self::validarSenha($novaSenha)) !== null) {
            throw new AppEducaExcecao('validation_error', 'Dados inválidos.', 422, ['password' => $mensagem]);
        }
        $conta = $this->contas->buscarPorEmail($emailNorm);
        if ($conta === null || !in_array($conta['status'], ['ativa', 'exclusao_pendente'], true)) {
            throw $this->codigoInvalido();
        }
        $this->conferirCodigo($conta, 'recuperar_senha', $codigo);
        $this->contas->atualizarSenha((int) $conta['id'], password_hash($novaSenha, PASSWORD_DEFAULT));
        // Posse do e-mail comprovada pelo código.
        $this->contas->marcarEmailVerificado((int) $conta['id']);
        $this->sessoes->revogarTodas((int) $conta['id']);
        $this->auditoria->registrar('senha_redefinida', ['conta_id' => (int) $conta['id']]);
    }

    /** @param array<string, mixed> $conta @return array<string, mixed> */
    public function serializar(array $conta): array
    {
        return [
            'id' => (string) $conta['uuid'],
            'name' => (string) $conta['nome'],
            'email' => (string) $conta['email'],
            'phone' => $conta['telefone'] !== null ? (string) $conta['telefone'] : null,
            'photo_url' => null,
            'email_verified' => $conta['email_verificado_em'] !== null,
            'status' => (string) $conta['status'],
            'created_at' => $this->iso($conta['criado_em'] ?? null),
        ];
    }

    public static function normalizarEmail(string $email): ?string
    {
        $email = strtolower(trim($email));
        if ($email === '' || strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }
        return $email;
    }

    /** Mínimo 8 caracteres, ao menos uma letra e um número. Máximo 72 bytes (limite do bcrypt). */
    public static function validarSenha(string $senha): ?string
    {
        if (strlen($senha) < 8) {
            return 'A senha deve ter pelo menos 8 caracteres.';
        }
        if (strlen($senha) > 72) {
            return 'A senha deve ter no máximo 72 caracteres.';
        }
        if (preg_match('/[A-Za-z]/', $senha) !== 1 || preg_match('/\d/', $senha) !== 1) {
            return 'A senha deve conter letras e números.';
        }
        return null;
    }

    /** @param array<string, mixed> $conta */
    /**
     * Entrada pelo cadastro já existente na escola (CPF + senha do portal).
     * Cria a conta App Educa se ainda não existir; se o e-mail já tiver conta com
     * outra senha, pede login global (`use_app_login`).
     *
     * @param array<string, mixed> $entrada code, cpf, password, email?, accepted_terms
     * @param array{device_id?:string,platform?:string,app_version?:string} $dispositivo
     * @return array<string, mixed> tokens + user + vinculo
     */
    public function entrarPelaEscola(array $entrada, array $dispositivo = []): array
    {
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('entrada_escola_ip', $ip, 20, 900);

        if (!$this->config->appAtivo()) {
            throw new AppEducaExcecao('app_unavailable', 'App Educa indisponível no momento.', 503);
        }

        $codigo = (string) ($entrada['code'] ?? $entrada['codigo'] ?? '');
        $cpf = (string) ($entrada['cpf'] ?? '');
        $senha = (string) ($entrada['password'] ?? $entrada['senha'] ?? '');
        $emailInformado = self::normalizarEmail((string) ($entrada['email'] ?? ''));
        $aceite = $entrada['accepted_terms'] ?? $entrada['aceite_termos'] ?? false;
        $aceiteOk = ($aceite === true || $aceite === 1 || $aceite === '1' || $aceite === 'true');

        $vinculos = new AppEducaVinculoService();
        $authEscola = $vinculos->autenticarResponsavelNaEscola($codigo, $cpf, $senha);
        $responsavel = $authEscola['responsavel'];
        $config = $authEscola['config'];

        $emailEscola = self::normalizarEmail((string) ($responsavel['email'] ?? ''));
        $email = $emailEscola ?? $emailInformado;
        if ($email === null) {
            throw new AppEducaExcecao('email_required', 'Informe o e-mail para criar sua conta App Educa.', 422, [
                'email' => 'Obrigatório quando a escola não tem e-mail do responsável.',
            ]);
        }

        $nome = trim((string) ($responsavel['nome'] ?? ''));
        if (mb_strlen($nome) < 3) {
            $nome = 'Responsável';
        }

        $conta = $this->contas->buscarPorEmail($email);
        $contaNova = false;
        if ($conta === null) {
            if (!$aceiteOk) {
                throw new AppEducaExcecao('validation_error', 'É necessário aceitar os termos de uso.', 422, [
                    'accepted_terms' => 'Obrigatório na primeira entrada.',
                ]);
            }
            if (!$this->config->cadastroAberto()) {
                throw new AppEducaExcecao('registration_closed', 'Cadastro indisponível no momento.', 403);
            }
            $id = $this->contas->criar($nome, $email, null, password_hash($senha, PASSWORD_DEFAULT));
            $conta = $this->contas->buscarPorId($id);
            if ($conta === null) {
                throw new \RuntimeException('Falha ao criar conta.');
            }
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : null;
            $this->lgpdModel->registrarConsentimento($id, 'termos_uso', $this->config->versaoTermos(), true, $ip, $ua);
            $this->lgpdModel->registrarConsentimento($id, 'politica_privacidade', $this->config->versaoPrivacidade(), true, $ip, $ua);
            $this->contas->marcarEmailVerificado($id);
            $conta = $this->contas->buscarPorId($id) ?? $conta;
            $contaNova = true;
            $this->auditoria->registrar('conta_criada_via_escola', [
                'conta_id' => $id, 'escola_id' => (int) $config['escola_id'],
            ]);
        } else {
            if ($conta['status'] === 'excluida' || $conta['status'] === 'suspensa') {
                throw new AppEducaExcecao('account_inactive', 'Conta indisponível. Use outro e-mail ou fale com o suporte.', 403);
            }
            // Conta App Educa já existe: só entra se a senha digitada (da escola) coincidir.
            if (!password_verify($senha, (string) $conta['senha_hash'])) {
                throw new AppEducaExcecao(
                    'use_app_login',
                    'Este e-mail já tem conta App Educa. Entre com e-mail e senha do App Educa e depois vincule a escola.',
                    409,
                    ['email' => $email]
                );
            }
            $this->contas->registrarLoginOk((int) $conta['id']);
        }

        $vinculo = $vinculos->vincularContaAoResponsavel($conta, $config, $responsavel, 'codigo_escola');
        $tokens = $this->sessoes->emitir($conta, $dispositivo);
        $this->auditoria->registrar('entrada_escola_ok', [
            'conta_id' => (int) $conta['id'], 'escola_id' => (int) $config['escola_id'],
        ]);

        return $tokens + [
            'user' => $this->serializar($conta),
            'vinculo' => $vinculo,
            'account_created' => $contaNova,
        ];
    }

    /**
     * Entrada pelo convite individual (QR/link/código). A posse do token prova o
     * convite da escola: cria a conta App Educa se preciso, vincula e emite sessão
     * — sem formulário de cadastro nem CPF/senha.
     *
     * @param array<string, mixed> $entrada invite_token|convite|token, email?, accepted_terms
     * @param array{device_id?:string,platform?:string,app_version?:string} $dispositivo
     * @return array<string, mixed> tokens + user + vinculo
     */
    public function entrarPeloConvite(array $entrada, array $dispositivo = []): array
    {
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('entrada_convite_ip', $ip, 20, 900);

        if (!$this->config->appAtivo()) {
            throw new AppEducaExcecao('app_unavailable', 'App Educa indisponível no momento.', 503);
        }

        $token = trim((string) ($entrada['invite_token'] ?? $entrada['convite'] ?? $entrada['token'] ?? ''));
        $emailInformado = self::normalizarEmail((string) ($entrada['email'] ?? ''));
        $aceite = $entrada['accepted_terms'] ?? $entrada['aceite_termos'] ?? false;
        $aceiteOk = ($aceite === true || $aceite === 1 || $aceite === '1' || $aceite === 'true');

        $vinculos = new AppEducaVinculoService();
        $prep = $vinculos->prepararEntradaPorConvite($token);
        $config = $prep['config'];
        $responsavel = $prep['responsavel'];

        $emailEscola = self::normalizarEmail((string) ($responsavel['email'] ?? ''));
        $email = $emailEscola ?? $emailInformado;
        if ($email === null) {
            throw new AppEducaExcecao(
                'email_required',
                'A escola não tem e-mail cadastrado para este responsável. Informe o seu e-mail para abrir o acesso.',
                422,
                ['email' => 'Obrigatório quando a escola não tem e-mail do responsável.']
            );
        }

        $nome = trim((string) ($responsavel['nome'] ?? ''));
        if (mb_strlen($nome) < 3) {
            $nome = 'Responsável';
        }

        $conta = $this->contas->buscarPorEmail($email);
        $contaNova = false;
        if ($conta === null) {
            if (!$aceiteOk) {
                throw new AppEducaExcecao('validation_error', 'É necessário aceitar os termos de uso.', 422, [
                    'accepted_terms' => 'Obrigatório na primeira entrada.',
                ]);
            }
            if (!$this->config->cadastroAberto()) {
                throw new AppEducaExcecao('registration_closed', 'Cadastro indisponível no momento.', 403);
            }
            // Senha aleatória: o responsável pode definir depois em "Esqueci a senha".
            $id = $this->contas->criar(
                $nome,
                $email,
                null,
                password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT)
            );
            $conta = $this->contas->buscarPorId($id);
            if ($conta === null) {
                throw new \RuntimeException('Falha ao criar conta.');
            }
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : null;
            $this->lgpdModel->registrarConsentimento($id, 'termos_uso', $this->config->versaoTermos(), true, $ip, $ua);
            $this->lgpdModel->registrarConsentimento($id, 'politica_privacidade', $this->config->versaoPrivacidade(), true, $ip, $ua);
            $this->contas->marcarEmailVerificado($id);
            $conta = $this->contas->buscarPorId($id) ?? $conta;
            $contaNova = true;
            $this->auditoria->registrar('conta_criada_via_convite', [
                'conta_id' => $id, 'escola_id' => (int) $config['escola_id'],
            ]);
        } else {
            if ($conta['status'] === 'excluida' || $conta['status'] === 'suspensa') {
                throw new AppEducaExcecao('account_inactive', 'Conta indisponível. Use outro e-mail ou fale com o suporte.', 403);
            }
            // Conta já existe: não emite sessão só com o token (evita takeover se o link vazar).
            throw new AppEducaExcecao(
                'use_app_login',
                'Este e-mail já tem conta App Educa. Entre com e-mail e senha e depois aceite o convite.',
                409,
                ['email' => $email]
            );
        }

        $vinculo = $vinculos->vincularPorConvite($conta, $token);
        $tokens = $this->sessoes->emitir($conta, $dispositivo);
        $this->auditoria->registrar('entrada_convite_ok', [
            'conta_id' => (int) $conta['id'], 'escola_id' => (int) $config['escola_id'],
        ]);

        return $tokens + [
            'user' => $this->serializar($conta),
            'vinculo' => $vinculo,
            'account_created' => $contaNova,
        ];
    }

    private function emitirCodigo(array $conta, string $finalidade): void
    {
        $contaId = (int) $conta['id'];
        if ($this->codigos->criadoRecentemente($contaId, $finalidade, self::REENVIO_SEGUNDOS)) {
            return;
        }
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $this->codigos->criar(
            $contaId,
            $finalidade,
            self::hashCodigo($contaId, $finalidade, $codigo),
            date('Y-m-d H:i:s', time() + self::CODIGO_VALIDADE_MIN * 60)
        );
        $this->email->enviarCodigo((string) $conta['email'], (string) $conta['nome'], $codigo, $finalidade, self::CODIGO_VALIDADE_MIN);
    }

    /** @param array<string, mixed> $conta */
    private function conferirCodigo(array $conta, string $finalidade, string $codigo): void
    {
        $codigo = preg_replace('/\D+/', '', $codigo) ?? '';
        $registro = $this->codigos->ultimoAberto((int) $conta['id'], $finalidade);
        if ($registro === null || strlen($codigo) !== 6) {
            throw $this->codigoInvalido();
        }
        if ((int) $registro['tentativas'] >= self::CODIGO_MAX_TENTATIVAS) {
            $this->codigos->consumir((int) $registro['id']);
            throw $this->codigoInvalido();
        }
        $esperado = (string) $registro['codigo_hash'];
        if (!hash_equals($esperado, self::hashCodigo((int) $conta['id'], $finalidade, $codigo))) {
            $this->codigos->incrementarTentativas((int) $registro['id']);
            throw $this->codigoInvalido();
        }
        $this->codigos->consumir((int) $registro['id']);
    }

    private static function hashCodigo(int $contaId, string $finalidade, string $codigo): string
    {
        return hash('sha256', $contaId . '|' . $finalidade . '|' . $codigo);
    }

    private function codigoInvalido(): AppEducaExcecao
    {
        return new AppEducaExcecao('invalid_code', 'Código inválido ou expirado.', 422);
    }

    private function iso($valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $t = strtotime((string) $valor);
        return $t === false ? null : date(DATE_ATOM, $t);
    }
}
