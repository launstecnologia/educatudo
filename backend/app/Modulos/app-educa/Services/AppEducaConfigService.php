<?php

namespace App\Modulos\AppEduca\Services;

use App\Helpers\AvatarUrlHelper;
use App\Modulos\AppEduca\Models\AppEducaConfigModel;

/**
 * Configuração do App Educa no MASTER: liga/desliga global, autorização do master por escola,
 * habilitação pela escola, identidade pública e código da escola.
 *
 * Padrão de toda escola nova: master_autoriza = 0 e escola_habilita = 0.
 */
class AppEducaConfigService
{
    private const ALFABETO_CODIGO = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    private const TAMANHO_CODIGO = 8;

    private AppEducaConfigModel $model;
    private AppEducaFeaturesService $features;
    private AppEducaAuditoriaService $auditoria;

    public function __construct(?AppEducaConfigModel $model = null, ?AppEducaFeaturesService $features = null, ?AppEducaAuditoriaService $auditoria = null)
    {
        $this->model = $model ?? new AppEducaConfigModel();
        $this->features = $features ?? new AppEducaFeaturesService($this->model);
        $this->auditoria = $auditoria ?? new AppEducaAuditoriaService();
    }

    public function appAtivo(): bool
    {
        return $this->model->obterGlobal('app_ativo', '1') === '1';
    }

    public function cadastroAberto(): bool
    {
        return $this->model->obterGlobal('cadastro_aberto', '1') === '1';
    }

    public function versaoTermos(): string
    {
        return (string) $this->model->obterGlobal('termos_versao', '1.0');
    }

    public function versaoPrivacidade(): string
    {
        return (string) $this->model->obterGlobal('privacidade_versao', '1.0');
    }

    /** @return array<string, mixed>|null */
    public function escola(int $escolaId): ?array
    {
        return $this->model->buscarEscola($escolaId);
    }

    /**
     * @param array<string, mixed>|null $config
     */
    public function disponivel(?array $config): bool
    {
        return $config !== null
            && $this->appAtivo()
            && (int) $config['escola_ativa'] === 1
            && (int) $config['master_autoriza'] === 1
            && (int) $config['escola_habilita'] === 1;
    }

    public function escolaDisponivel(int $escolaId): bool
    {
        return $this->disponivel($this->model->buscarEscola($escolaId));
    }

    /**
     * Resumo do status para os painéis.
     *
     * @return array{master_autoriza:bool,escola_habilita:bool,disponivel:bool,motivo:?string}
     */
    public function status(?array $config): array
    {
        $master = $config !== null && (int) $config['master_autoriza'] === 1;
        $escola = $config !== null && (int) $config['escola_habilita'] === 1;
        $motivo = null;
        if (!$this->appAtivo()) {
            $motivo = 'O App Educa está desligado globalmente.';
        } elseif (!$master) {
            $motivo = 'Aguardando autorização do master.';
        } elseif (!$escola) {
            $motivo = 'A escola ainda não habilitou o App Educa.';
        } elseif ($config !== null && (int) $config['escola_ativa'] !== 1) {
            $motivo = 'Escola inativa.';
        }
        return ['master_autoriza' => $master, 'escola_habilita' => $escola, 'disponivel' => $motivo === null, 'motivo' => $motivo];
    }

    public function autorizarPeloMaster(int $escolaId, bool $autoriza, ?int $masterUserId): void
    {
        $this->model->definirAutorizacaoMaster($escolaId, $autoriza, $masterUserId);
        $this->auditoria->registrar($autoriza ? 'master_autorizou_escola' : 'master_revogou_escola', [
            'escola_id' => $escolaId, 'ator' => 'master', 'ator_id' => $masterUserId,
        ]);
    }

    public function habilitarPelaEscola(int $escolaId, bool $habilita, ?int $usuarioId): void
    {
        $config = $this->model->buscarEscola($escolaId);
        if ($habilita && ($config === null || (int) $config['master_autoriza'] !== 1)) {
            throw new AppEducaExcecao('not_authorized_by_master', 'O App Educa ainda não foi autorizado para esta escola.', 403);
        }
        $this->model->definirHabilitacaoEscola($escolaId, $habilita);
        if ($habilita && $config !== null && ($config['codigo_escola'] ?? null) === null) {
            $this->gerarCodigoEscola($escolaId);
        }
        $this->auditoria->registrar($habilita ? 'escola_habilitou_app' : 'escola_desabilitou_app', [
            'escola_id' => $escolaId, 'ator' => 'escola', 'ator_id' => $usuarioId,
        ]);
    }

    /** @param array<string, mixed> $entrada formulário com checkboxes por feature */
    public function salvarFeaturesMaster(int $escolaId, array $entrada, ?int $masterUserId): void
    {
        $this->model->gravarFeaturesMaster($escolaId, $this->features->mapaDeFormulario($entrada));
        $this->auditoria->registrar('master_atualizou_features', ['escola_id' => $escolaId, 'ator' => 'master', 'ator_id' => $masterUserId]);
    }

    /** @param array<string, mixed> $entrada */
    public function salvarFeaturesEscola(int $escolaId, array $entrada, ?int $usuarioId): void
    {
        $config = $this->model->buscarEscola($escolaId);
        if ($config === null) {
            throw new AppEducaExcecao('not_authorized_by_master', 'O App Educa ainda não foi autorizado para esta escola.', 403);
        }
        $liberadas = $this->features->liberadasPeloMaster($config);
        $mapa = $this->features->mapaDeFormulario($entrada);
        foreach ($mapa as $chave => $ligada) {
            // A escola não consegue ligar o que o master bloqueou.
            if (!($liberadas[$chave] ?? false)) {
                $mapa[$chave] = false;
            }
        }
        $this->model->gravarFeaturesEscola($escolaId, $mapa);
        $this->auditoria->registrar('escola_atualizou_features', ['escola_id' => $escolaId, 'ator' => 'escola', 'ator_id' => $usuarioId]);
    }

    /**
     * @param array<string, mixed> $entrada
     * @return array<string, mixed> dados validados e gravados
     */
    public function salvarIdentidade(int $escolaId, array $entrada, ?int $usuarioId): array
    {
        $dados = [
            'nome_exibicao' => $this->texto($entrada['nome_exibicao'] ?? null, 160, 'nome_exibicao'),
            'cor_primaria' => $this->cor($entrada['cor_primaria'] ?? null),
            'logo_url' => $this->url($entrada['logo_url'] ?? null),
            'mensagem_boas_vindas' => $this->texto($entrada['mensagem_boas_vindas'] ?? null, 500, 'mensagem_boas_vindas'),
            'permite_codigo' => $this->booleano($entrada['permite_codigo'] ?? null) ? 1 : 0,
            'permite_convite' => $this->booleano($entrada['permite_convite'] ?? null) ? 1 : 0,
        ];
        $this->model->gravarIdentidade($escolaId, $dados);
        $this->auditoria->registrar('escola_atualizou_identidade', ['escola_id' => $escolaId, 'ator' => 'escola', 'ator_id' => $usuarioId]);
        return $dados;
    }

    /** Gera (ou regera, invalidando o anterior) o código público da escola. */
    public function gerarCodigoEscola(int $escolaId, ?int $usuarioId = null): string
    {
        $alfabeto = self::ALFABETO_CODIGO;
        for ($tentativa = 0; $tentativa < 20; $tentativa++) {
            $codigo = '';
            for ($i = 0; $i < self::TAMANHO_CODIGO; $i++) {
                $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
            if (!$this->model->codigoExiste($codigo)) {
                $this->model->gravarCodigo($escolaId, $codigo);
                $this->auditoria->registrar('codigo_escola_gerado', ['escola_id' => $escolaId, 'ator' => 'escola', 'ator_id' => $usuarioId]);
                return $codigo;
            }
        }
        throw new \RuntimeException('Não foi possível gerar um código de escola único.');
    }

    /**
     * Identidade pública da escola no formato do contrato do app (sem escola_id nem slug).
     * Se cor/logo do App Educa estiverem vazios, herda a aparência da escola (config_layout).
     *
     * @param array<string, mixed> $config
     * @return array{code:string,name:string,logo_url:?string,theme:array<string,string>,welcome_message:?string,link_methods:list<string>}
     */
    public function identidadePublica(array $config): array
    {
        $config = $this->enriquecerComAparenciaDaEscola($config);
        $nome = trim((string) ($config['nome_exibicao'] ?? ''));
        $cor = $config['cor_primaria'] !== null && $config['cor_primaria'] !== '' ? (string) $config['cor_primaria'] : null;
        $logo = $config['logo_url'] !== null && $config['logo_url'] !== '' ? (string) $config['logo_url'] : null;
        $metodos = [];
        if ((int) ($config['permite_codigo'] ?? 1) === 1) {
            $metodos[] = 'credentials';
        }
        if ((int) ($config['permite_convite'] ?? 1) === 1) {
            $metodos[] = 'invite';
        }
        return [
            'code' => $config['codigo_escola'] !== null ? (string) $config['codigo_escola'] : '',
            'name' => $nome !== '' ? $nome : (string) ($config['escola_nome'] ?? ''),
            'logo_url' => $logo !== null ? $this->absolutizarUrl($logo, $config) : null,
            'theme' => $cor !== null ? ['primary' => $cor, 'primary_color' => $cor] : [],
            'welcome_message' => $config['mensagem_boas_vindas'] !== null && $config['mensagem_boas_vindas'] !== '' ? (string) $config['mensagem_boas_vindas'] : null,
            'link_methods' => $metodos,
        ];
    }

    /**
     * Completa cor/logo ausentes com a aparência já configurada no painel da escola.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function enriquecerComAparenciaDaEscola(array $config): array
    {
        $precisaCor = trim((string) ($config['cor_primaria'] ?? '')) === '';
        $logoAtual = trim((string) ($config['logo_url'] ?? ''));
        $precisaLogo = $logoAtual === '';
        // Mesmo com logo salva: se parecer a 1x1 (ícone EducaTudo), tenta o brasão.
        $podeAtualizarIcone1x1 = $logoAtual !== '' && str_contains($logoAtual, 'logo_1x1');
        if (!$precisaCor && !$precisaLogo && !$podeAtualizarIcone1x1) {
            return $config;
        }
        $escolaId = (int) ($config['escola_id'] ?? 0);
        if ($escolaId <= 0) {
            return $config;
        }
        try {
            $db = (new AppEducaTenantService())->conexao($escolaId);
            $linhas = $db->fetchAll(
                "SELECT config_key, config_value FROM config_layout
                 WHERE config_key IN (
                    'primary_color', 'button_primary_color',
                    'logo_navbar_url', 'logo_use_navbar', 'logo_login_url', 'logo_use_login',
                    'logo_horizontal_url', 'logo_url', 'logo_1x1_url',
                    'logo_horizontal_white_url', 'logo_white_url'
                 )"
            );
            $mapa = [];
            foreach ($linhas as $linha) {
                $chave = (string) ($linha['config_key'] ?? '');
                $valor = trim((string) ($linha['config_value'] ?? ''));
                if ($chave !== '' && $valor !== '') {
                    $mapa[$chave] = $valor;
                }
            }
            if ($precisaCor) {
                foreach (['button_primary_color', 'primary_color'] as $chave) {
                    $candidato = $mapa[$chave] ?? '';
                    if (preg_match('/^#[0-9A-Fa-f]{6}$/', $candidato) === 1) {
                        $config['cor_primaria'] = strtoupper($candidato);
                        break;
                    }
                }
            }
            $logo1x1 = trim((string) ($mapa['logo_1x1_url'] ?? ''));
            $logoEhSoIcone = $logoAtual !== '' && $logo1x1 !== '' && $logoAtual === $logo1x1;
            if ($precisaLogo || $logoEhSoIcone) {
                // Mesma prioridade visual do menu/login da escola (logo_1x1 por último:
                // em algumas escolas é só o ícone EducaTudo, não a marca da escola).
                $mapaChave = [
                    'logo' => $mapa['logo_url'] ?? '',
                    'logo_horizontal' => $mapa['logo_horizontal_url'] ?? '',
                    'logo_1x1' => $mapa['logo_1x1_url'] ?? '',
                    'logo_white' => $mapa['logo_white_url'] ?? '',
                    'logo_horizontal_white' => $mapa['logo_horizontal_white_url'] ?? '',
                    'logo_navbar' => $mapa['logo_navbar_url'] ?? '',
                    'logo_login' => $mapa['logo_login_url'] ?? '',
                ];
                $candidatos = [];
                foreach (['logo_navbar_url', 'logo_use_navbar', 'logo_login_url', 'logo_use_login'] as $chaveDireta) {
                    if ($chaveDireta === 'logo_use_navbar' || $chaveDireta === 'logo_use_login') {
                        $uso = $mapa[$chaveDireta] ?? '';
                        if ($uso !== '' && !empty($mapaChave[$uso])) {
                            $candidatos[] = $mapaChave[$uso];
                        }
                        continue;
                    }
                    if (!empty($mapa[$chaveDireta])) {
                        $candidatos[] = $mapa[$chaveDireta];
                    }
                }
                foreach (['logo_horizontal_url', 'logo_url', 'logo_1x1_url'] as $chave) {
                    if (!empty($mapa[$chave])) {
                        $candidatos[] = $mapa[$chave];
                    }
                }
                foreach ($candidatos as $candidato) {
                    $candidato = trim((string) $candidato);
                    if ($candidato === '') {
                        continue;
                    }
                    // Ao trocar ícone 1x1, só aceita se for outra URL (brasão/horizontal).
                    if ($logoEhSoIcone && $candidato === $logo1x1) {
                        continue;
                    }
                    $config['logo_url'] = $candidato;
                    break;
                }
            }
        } catch (\Throwable $e) {
            error_log('[AppEduca] fallback aparência escola ' . $escolaId . ': ' . $e->getMessage());
        }
        return $config;
    }

    /**
     * URL absoluta no domínio da escola (logo, foto, media/serve).
     * No App Educa a constante URL aponta para a API global — não use-a para mídia do tenant.
     *
     * @param array<string, mixed> $config
     */
    public function absolutizarUrl(string $url, array $config): string
    {
        $url = trim($url);
        if ($url === '') {
            return $url;
        }
        if (preg_match('#^https?://#i', $url) === 1) {
            $path = parse_url($url, PHP_URL_PATH);
            $query = parse_url($url, PHP_URL_QUERY);
            if (!is_string($path) || $path === '') {
                return $url;
            }
            $relativo = $path . (is_string($query) && $query !== '' ? '?' . $query : '');
            $comHostEscola = $this->comHostDaEscola($relativo, $config);
            return $comHostEscola !== $relativo ? $comHostEscola : $url;
        }
        if (!str_starts_with($url, '/')) {
            return $url;
        }
        return $this->comHostDaEscola($url, $config);
    }

    /**
     * Foto/avatar do tenant: normaliza caminho legado e ancora no domínio da escola.
     * Não usa `define(TENANT_SLUG)` — a listagem de vínculos pode misturar várias escolas.
     *
     * @param array<string, mixed> $config
     */
    public function urlMidiaEscola(?string $raw, array $config): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        $slug = trim((string) ($config['escola_slug'] ?? ''));
        if ($slug === '' && defined('TENANT_SLUG')) {
            $slug = trim((string) TENANT_SLUG);
        }

        $pathOnly = parse_url($raw, PHP_URL_PATH);
        $pathOnly = is_string($pathOnly) && $pathOnly !== '' ? $pathOnly : $raw;

        if (str_contains($pathOnly, '/media/serve') || str_contains($raw, 'media/serve')) {
            $query = [];
            $queryString = parse_url($raw, PHP_URL_QUERY);
            if (is_string($queryString) && $queryString !== '') {
                parse_str($queryString, $query);
            }
            if ($slug !== '' && empty($query['tenant'])) {
                $query['tenant'] = $slug;
            }
            $path = '/media/serve' . ($query !== [] ? '?' . http_build_query($query) : '');
            return $this->absolutizarUrl($path, $config);
        }

        if (str_contains($pathOnly, '/uploads/avatars/') || str_contains($pathOnly, 'uploads/avatars/')) {
            $filename = basename($pathOnly);
            if ($filename !== '' && $filename !== '.' && $filename !== '..') {
                return $this->absolutizarUrl(
                    AvatarUrlHelper::buildStoredAvatarPath($filename, $slug !== '' ? $slug : null),
                    $config
                );
            }
        }

        $normalizado = AvatarUrlHelper::normalizeAdminAvatarUrl($raw);
        if ($normalizado === null || $normalizado === '') {
            return null;
        }
        if ($slug !== '' && str_contains($normalizado, 'media/serve')) {
            $normalizado = $this->forcarTenantNaUrl($normalizado, $slug);
        }
        return $this->absolutizarUrl($normalizado, $config);
    }

    /** Garante `tenant=` com o slug da escola do vínculo (não o da sessão/API global). */
    private function forcarTenantNaUrl(string $url, string $slug): string
    {
        $path = parse_url($url, PHP_URL_PATH);
        $queryString = parse_url($url, PHP_URL_QUERY);
        $query = [];
        if (is_string($queryString) && $queryString !== '') {
            parse_str($queryString, $query);
        }
        $query['tenant'] = $slug;
        $base = is_string($path) && $path !== '' ? $path : '/media/serve';
        return $base . '?' . http_build_query($query);
    }

    /** @param array<string, mixed> $config */
    private function comHostDaEscola(string $pathComQuery, array $config): string
    {
        $host = trim((string) ($config['escola_dominio'] ?? ''));
        if ($host === '' && defined('TENANT_DOMAIN')) {
            $host = trim((string) TENANT_DOMAIN);
        }
        if ($host === '') {
            $host = trim((string) env('APP_URL', ''));
        }
        $host = preg_replace('#^https?://#i', '', $host) ?? '';
        $host = rtrim($host, '/');
        if ($host === '') {
            return $pathComQuery;
        }
        return 'https://' . $host . $pathComQuery;
    }

    /** @return list<array<string, mixed>> */
    public function listarGlobal(): array
    {
        return $this->model->listarEscolas();
    }

    /** @param array<string, mixed> $entrada */
    public function salvarGlobais(array $entrada, ?int $masterUserId): void
    {
        $this->model->gravarGlobal('app_ativo', $this->booleano($entrada['app_ativo'] ?? null) ? '1' : '0');
        $this->model->gravarGlobal('cadastro_aberto', $this->booleano($entrada['cadastro_aberto'] ?? null) ? '1' : '0');
        $features = $this->features->mapaDeFormulario(is_array($entrada['features'] ?? null) ? $entrada['features'] : []);
        $json = json_encode($features, JSON_UNESCAPED_UNICODE);
        $this->model->gravarGlobal('features_master', $json !== false ? $json : '{}');
        foreach (['termos_versao', 'privacidade_versao'] as $chave) {
            $versao = trim((string) ($entrada[$chave] ?? ''));
            if ($versao !== '' && preg_match('/^[0-9A-Za-z._-]{1,20}$/', $versao) === 1) {
                $this->model->gravarGlobal($chave, $versao);
            }
        }
        $this->auditoria->registrar('master_atualizou_config_global', ['ator' => 'master', 'ator_id' => $masterUserId]);
    }

    private function texto($valor, int $max, string $campo): ?string
    {
        $texto = trim(strip_tags((string) ($valor ?? '')));
        if ($texto === '') {
            return null;
        }
        if (mb_strlen($texto) > $max) {
            throw new AppEducaExcecao('validation_error', "O campo {$campo} excede {$max} caracteres.", 422, [$campo => 'Muito longo.']);
        }
        return $texto;
    }

    private function cor($valor): ?string
    {
        $cor = trim((string) ($valor ?? ''));
        if ($cor === '') {
            return null;
        }
        if (preg_match('/^#[0-9a-fA-F]{6}$/', $cor) !== 1) {
            throw new AppEducaExcecao('validation_error', 'Cor inválida. Use o formato #RRGGBB.', 422, ['cor_primaria' => 'Formato inválido.']);
        }
        return strtoupper($cor);
    }

    /** Aceita URL https absoluta ou caminho relativo iniciado em "/". */
    private function url($valor): ?string
    {
        $url = trim((string) ($valor ?? ''));
        if ($url === '') {
            return null;
        }
        $ehHttps = preg_match('#^https://[^\s<>"\']+$#i', $url) === 1;
        $ehRelativo = preg_match('#^/(?!/)[^\s<>"\']*$#', $url) === 1;
        if ((!$ehHttps && !$ehRelativo) || strlen($url) > 500) {
            throw new AppEducaExcecao('validation_error', 'URL da logo inválida. Use https:// ou um caminho iniciado em /.', 422, ['logo_url' => 'URL inválida.']);
        }
        return $url;
    }

    private function booleano($valor): bool
    {
        return $valor === true || $valor === 1 || $valor === '1' || $valor === 'on' || $valor === 'true';
    }
}
