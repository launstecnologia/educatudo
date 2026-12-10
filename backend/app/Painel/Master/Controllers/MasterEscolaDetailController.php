<?php

namespace App\Painel\Master\Controllers;


use App\Core\BaseController;
use App\Core\CreditosDecimalHelper;
use App\Core\CreditosModuleRegistry;
use App\Core\Database;
use App\Services\ImagemSliderService;
use App\Core\LayoutHelper;
use App\Core\Logger;
use App\Services\MasterProvasAoVivoService;
use App\Core\MasterSecretVault;
use App\Services\MediaStorageService;
use App\Core\ModuloCatalogo;
use App\Core\MysqlProvisioningService;
use App\Painel\Master\Services\LimparDadosEscolaEducaService;
use App\Painel\Master\Services\MasterCortesiaTudiCoinsService;
use App\Painel\Master\Services\MasterEscolaTudiCoinsResumoService;
use App\Painel\Master\Services\MasterFilaService;
use App\Painel\Master\Services\MasterPlanoEscolaService;
use App\Painel\Master\Services\SchemaTenantService;

if (!class_exists(__NAMESPACE__ . '\\MasterEscolaDetailController', false)) {

class MasterEscolaDetailController extends BaseController
{
    private const SESSION_MASTER_USER_ID = 'master_user_id';
    private static $MODULE_VALID_VALUES = ['1', '0'];
    private static $RELEASE_CHANNEL_VALUES = ['stable', 'canary'];

    private function getModulosCatalogo(): array
    {
        if (!class_exists('ModuloCatalogo', false)) {
        }
        return ModuloCatalogo::paraMaster();
    }

    private function getReleaseCatalog(): array
    {
        $path = dirname(__DIR__, 3) . '/config/release_versions.php';
        if (!is_file($path)) {
            return [];
        }

        $rows = require $path;
        if (!is_array($rows)) {
            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $value = trim((string)($row['value'] ?? ''));
            if ($value === '') {
                continue;
            }
            $label = trim((string)($row['label'] ?? $value));
            $commit = trim((string)($row['commit'] ?? ''));
            if ($commit !== '' && preg_match('/^[a-f0-9]{7,40}$/i', $commit) !== 1) {
                $commit = '';
            }
            $out[] = ['value' => $value, 'label' => $label, 'commit' => $commit];
        }

        return $out;
    }

    public function __construct()
    {
        parent::__construct();
    }

    private function parseMoneyToCentavos($value): int
    {
        $reais = CreditosDecimalHelper::parsePost($value);
        return (int) round($reais * 100);
    }

    private function requireMaster(): void
    {
        if (empty($_SESSION[self::SESSION_MASTER_USER_ID])) {
            header('Location: ' . URL . '/master');
            exit;
        }
    }

    private function getEscolaOrFail(int $id): array
    {
        $db = Database::getInstance();
        $escola = $db->query(
            "SELECT e.*, b.host AS db_host, b.porta AS db_porta, b.nome_banco AS db_nome_banco,
                    b.usuario AS db_usuario, b.senha_criptografada AS db_senha
             FROM escolas e
             LEFT JOIN config_escolas_banco b ON b.escola_id = e.id
             WHERE e.id = ?",
            [$id]
        )->fetch(\PDO::FETCH_ASSOC);

        if (!$escola) {
            $this->setFlashMessage('Escola não encontrada.', 'error');
            header('Location: ' . URL . '/master/escolas');
            exit;
        }

        return $escola;
    }

    private function getTenantPdo(int $escolaId): ?\PDO
    {
        $db = Database::getInstance();
        $banco = $db->fetch(
            "SELECT host, porta, nome_banco, usuario, senha_criptografada FROM config_escolas_banco WHERE escola_id = ?",
            [$escolaId]
        );
        return $banco ? $this->connectTenant($banco) : null;
    }

    private function connectTenant(array $banco): ?\PDO
    {
        $host = $banco['db_host'] ?? $banco['host'] ?? null;
        $port = (int) ($banco['db_porta'] ?? $banco['porta'] ?? 3306);
        $dbName = $banco['db_nome_banco'] ?? $banco['nome_banco'] ?? null;
        $user = $banco['db_usuario'] ?? $banco['usuario'] ?? null;
        $pass = MasterSecretVault::decryptDbPassword($banco['db_senha'] ?? $banco['senha_criptografada'] ?? '');

        if (!$host || !$dbName || !$user) {
            return null;
        }

        $dsn = "mysql:host={$host};port={$port};dbname={$dbName};charset=utf8mb4";
        try {
            $pdo = new \PDO($dsn, $user, $pass, [
                \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
            ]);
            $pdo->exec("SET time_zone = '-03:00'");
            $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
            return $pdo;
        } catch (\PDOException $e) {
            return null;
        }
    }

    private function ensureTenantWalletColumns(\PDO $pdo): void
    {
        $saldoEscola = $pdo->query("SHOW COLUMNS FROM carteira_usuarios LIKE 'saldo_escola'")->fetch(\PDO::FETCH_ASSOC);
        if (!$saldoEscola) {
            $pdo->exec("ALTER TABLE carteira_usuarios ADD COLUMN saldo_escola DECIMAL(14,4) NOT NULL DEFAULT 0.0000 AFTER saldo");
            $pdo->exec("UPDATE carteira_usuarios SET saldo_escola = COALESCE(saldo, 0)");
        }

        $saldoComprado = $pdo->query("SHOW COLUMNS FROM carteira_usuarios LIKE 'saldo_comprado'")->fetch(\PDO::FETCH_ASSOC);
        if (!$saldoComprado) {
            $pdo->exec("ALTER TABLE carteira_usuarios ADD COLUMN saldo_comprado DECIMAL(14,4) NOT NULL DEFAULT 0.0000 AFTER saldo_escola");
        }

        $saldoOrigem = $pdo->query("SHOW COLUMNS FROM carteira_movimentacoes LIKE 'saldo_origem'")->fetch(\PDO::FETCH_ASSOC);
        if (!$saldoOrigem) {
            $pdo->exec("ALTER TABLE carteira_movimentacoes ADD COLUMN saldo_origem ENUM('escola','comprado','misto') NULL DEFAULT NULL AFTER tipo");
            $pdo->exec(
                "UPDATE carteira_movimentacoes
                 SET saldo_origem = CASE
                    WHEN tipo IN ('compra', 'recarga_plano') THEN 'comprado'
                    WHEN tipo IN ('recarga_mensal', 'recarga_inicial', 'cortesia') THEN 'escola'
                    WHEN tipo IN ('consumo', 'estorno') THEN 'misto'
                    ELSE NULL
                 END
                 WHERE saldo_origem IS NULL"
            );
        }

        $observacao = $pdo->query("SHOW COLUMNS FROM carteira_movimentacoes LIKE 'observacao'")->fetch(\PDO::FETCH_ASSOC);
        if (!$observacao) {
            $pdo->exec("ALTER TABLE carteira_movimentacoes ADD COLUMN observacao TEXT NULL AFTER referencia_id");
        }

        $enumRow = $pdo->query(
            "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'carteira_usuarios'
               AND COLUMN_NAME = 'user_type'
             LIMIT 1"
        )->fetch(\PDO::FETCH_ASSOC);
        $colType = strtolower((string) ($enumRow['COLUMN_TYPE'] ?? ''));
        if ($colType !== '' && (strpos($colType, "'escola'") === false || strpos($colType, "'admin'") === false)) {
            $pdo->exec("ALTER TABLE carteira_usuarios MODIFY COLUMN user_type ENUM('aluno','professor','escola','admin') NOT NULL");
            $pdo->exec("ALTER TABLE carteira_movimentacoes MODIFY COLUMN user_type ENUM('aluno','professor','escola','admin') NOT NULL");
        }
    }

    private function getTenantWalletSaldos(\PDO $pdo, string $userType, int $userId): array
    {
        $st = $pdo->prepare("SELECT saldo, saldo_escola, saldo_comprado FROM carteira_usuarios WHERE user_type = ? AND user_id = ?");
        $st->execute([$userType, $userId]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$row) {
            $pdo->prepare(
                "INSERT INTO carteira_usuarios (user_type, user_id, saldo, saldo_escola, saldo_comprado) VALUES (?, ?, 0, 0, 0)"
            )->execute([$userType, $userId]);
            return ['saldo' => 0.0, 'saldo_escola' => 0.0, 'saldo_comprado' => 0.0];
        }

        return [
            'saldo' => CreditosDecimalHelper::fromSignedScalar($row['saldo'] ?? 0, 0.0),
            'saldo_escola' => CreditosDecimalHelper::fromSignedScalar($row['saldo_escola'] ?? 0, 0.0),
            'saldo_comprado' => CreditosDecimalHelper::fromSignedScalar($row['saldo_comprado'] ?? 0, 0.0),
        ];
    }

    private function saveTenantWalletSaldos(\PDO $pdo, string $userType, int $userId, float $saldoEscola, float $saldoComprado): void
    {
        $saldoEscola = CreditosDecimalHelper::fromScalar($saldoEscola, 0.0);
        $saldoComprado = CreditosDecimalHelper::fromScalar($saldoComprado, 0.0);
        $saldoTotal = CreditosDecimalHelper::fromScalar($saldoEscola + $saldoComprado, 0.0);
        $pdo->prepare(
            "UPDATE carteira_usuarios
             SET saldo = ?, saldo_escola = ?, saldo_comprado = ?, updated_at = NOW()
             WHERE user_type = ? AND user_id = ?"
        )->execute([$saldoTotal, $saldoEscola, $saldoComprado, $userType, $userId]);
    }

    private function creditarCortesiaUsuario(\PDO $pdo, string $userType, int $userId, float $valor, string $observacao): void
    {
        $valor = CreditosDecimalHelper::fromScalar($valor, 0.0);
        if ($valor <= 0) {
            return;
        }
        $this->ensureTenantWalletColumns($pdo);
        $pdo->beginTransaction();
        try {
            $wallet = $this->getTenantWalletSaldos($pdo, $userType, $userId);
            $saldoEscola = round((float) ($wallet['saldo_escola'] ?? 0.0) + $valor, CreditosDecimalHelper::SCALE);
            $saldoComprado = (float) ($wallet['saldo_comprado'] ?? 0.0);
            $this->saveTenantWalletSaldos($pdo, $userType, $userId, $saldoEscola, $saldoComprado);
            $pdo->prepare(
                "INSERT INTO carteira_movimentacoes
                    (user_type, user_id, tipo, saldo_origem, valor, modulo_key, referencia_id, observacao)
                 VALUES (?, ?, 'cortesia', 'escola', ?, NULL, NULL, ?)"
            )->execute([$userType, $userId, $valor, $observacao]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private function renovarSaldoEscolaUsuarios(
        \PDO $pdo,
        string $userType,
        ?string $tableName,
        float $novoSaldoEscola,
        ?int $userIdUnico = null,
        ?array $idsInformados = null
    ): int {
        $novoSaldoEscola = CreditosDecimalHelper::fromScalar($novoSaldoEscola, 0.0);

        if ($idsInformados !== null) {
            $ids = array_values(array_filter(array_map('intval', $idsInformados)));
        } elseif ($userIdUnico !== null) {
            $ids = [$userIdUnico];
        } elseif ($tableName !== null && $tableName !== '') {
            $ids = $pdo->query("SELECT id FROM {$tableName} WHERE ativo = 1")->fetchAll(\PDO::FETCH_COLUMN);
        } else {
            return 0;
        }

        $renovados = 0;
        $insertMov = $pdo->prepare(
            "INSERT INTO carteira_movimentacoes
                (user_type, user_id, tipo, saldo_origem, valor, modulo_key, referencia_id, observacao)
             VALUES (?, ?, 'recarga_mensal', 'escola', ?, NULL, NULL, ?)"
        );

        foreach ($ids as $rawId) {
            $userId = (int) $rawId;
            $wallet = $this->getTenantWalletSaldos($pdo, $userType, $userId);
            $saldoComprado = (float) ($wallet['saldo_comprado'] ?? 0.0);
            $saldoEscolaAtual = (float) ($wallet['saldo_escola'] ?? 0.0);
            $delta = round($novoSaldoEscola - $saldoEscolaAtual, 4);

            $this->saveTenantWalletSaldos($pdo, $userType, $userId, $novoSaldoEscola, $saldoComprado);

            if (abs($delta) > 0.00009) {
                $observacao = sprintf(
                    'Renovação manual do saldo da escola para %s créditos.',
                    CreditosDecimalHelper::formatDisplay($novoSaldoEscola)
                );
                $insertMov->execute([$userType, $userId, $delta, $observacao]);
            }
            $renovados++;
        }

        return $renovados;
    }

    private function getLayoutConfig(int $escolaId): array
    {
        $db = Database::getInstance();
        $rows = $db->query(
            "SELECT config_key, config_value FROM config_escolas_layout WHERE escola_id = ?",
            [$escolaId]
        )->fetchAll(\PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $r) {
            $out[$r['config_key']] = $r['config_value'];
        }
        return $out;
    }

    /**
     * Lê config_layout diretamente do banco da escola (tenant).
     */
    private function getTenantLayoutConfig(array $escola): array
    {
        $pdo = $this->connectTenant($escola);
        if (!$pdo) {
            return [];
        }

        try {
            $rows = $pdo->query("SELECT config_key, config_value FROM config_layout")->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            $k = (string)($r['config_key'] ?? '');
            if ($k === '') {
                continue;
            }
            $out[$k] = (string)($r['config_value'] ?? '');
        }
        return $out;
    }

    /**
     * Master usa config_escolas_layout; se faltar valor, faz fallback para config_layout do tenant.
     */
    private function getMergedLayoutConfig(int $escolaId, array $escola): array
    {
        $master = $this->getLayoutConfig($escolaId);
        $tenant = $this->getTenantLayoutConfig($escola);

        if (empty($tenant)) {
            return $master;
        }

        foreach ($tenant as $key => $value) {
            $current = $master[$key] ?? null;
            if ($current === null || trim((string)$current) === '') {
                $master[$key] = $value;
            }
        }

        // O admin da escola grava direto no banco dela. Essa cópia é a que o sistema usa.
        foreach (LayoutHelper::chavesIdentidadeVisual() as $chaveVisual) {
            if (!array_key_exists($chaveVisual, $tenant)) {
                continue;
            }
            $master[$chaveVisual] = (string) $tenant[$chaveVisual];
        }

        // Compatibilidade: prompts antigos salvos com chaves "prompt_gerar_*"
        $promptAliases = [
            'prompt_tema' => 'prompt_gerar_tema_redacao',
            'prompt_correcao' => 'prompt_corrigir_redacao',
            'prompt_ocr' => 'prompt_transcrever_imagem',
            'prompt_prova' => 'prompt_gerar_prova',
            'prompt_exercicios_jornada' => 'prompt_gerar_exercicios_jornada',
            'prompt_exercicios_personalizados' => 'prompt_gerar_exercicios_personalizados',
        ];
        foreach ($promptAliases as $uiKey => $legacyKey) {
            $uiValue = trim((string)($master[$uiKey] ?? ''));
            if ($uiValue === '') {
                $legacyValue = trim((string)($master[$legacyKey] ?? ''));
                if ($legacyValue !== '') {
                    $master[$uiKey] = $legacyValue;
                }
            }
        }

        return $master;
    }

    private function getEscolaSlug(int $escolaId): string
    {
        $db = Database::getInstance();
        $row = $db->query("SELECT slug FROM escolas WHERE id = ? LIMIT 1", [$escolaId])->fetch(\PDO::FETCH_ASSOC);
        return strtolower(trim((string) ($row['slug'] ?? '')));
    }

    private function setLayoutConfig(int $escolaId, array $config): void
    {
        $db = Database::getInstance();
        foreach ($config as $key => $value) {
            if ($key === '' || strlen($key) > 128) continue;
            $db->query(
                "INSERT INTO config_escolas_layout (escola_id, config_key, config_value) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)",
                [$escolaId, $key, (string) $value]
            );
        }
    }

    private function removeLayoutConfigKey(int $escolaId, string $key): void
    {
        if ($key === '') return;
        $db = Database::getInstance();
        $db->query("DELETE FROM config_escolas_layout WHERE escola_id = ? AND config_key = ?", [$escolaId, $key]);
    }


    /**
     * Copia config_escolas_layout para o config_layout da escola.
     * $apenasChaves limita a cópia. Sem isso, cor e logo antigos do Master
     * sobrescrevem o visual que a escola já salvou no próprio banco.
     *
     * @param list<string>|null $apenasChaves
     */
    private function syncLayoutToTenant(int $escolaId, ?array $apenasChaves = null): void
    {
        $db = Database::getInstance();
        $layout = $this->getLayoutConfig($escolaId);
        if (empty($layout)) return;

        $slug = $this->getEscolaSlug($escolaId);
        if ($slug !== '') {
            $layout['tenant_slug'] = $slug;
            $this->setLayoutConfig($escolaId, ['tenant_slug' => $slug]);
        }

        $banco = $db->query(
            "SELECT host, porta, nome_banco, usuario, senha_criptografada FROM config_escolas_banco WHERE escola_id = ?",
            [$escolaId]
        )->fetch(\PDO::FETCH_ASSOC);

        if ($banco) {
            $port = (int) ($banco['porta'] ?? 3306);
            $dsn = "mysql:host={$banco['host']};port={$port};dbname={$banco['nome_banco']};charset=utf8mb4";
            try {
                $pdo = new \PDO($dsn, $banco['usuario'], MasterSecretVault::decryptDbPassword($banco['senha_criptografada'] ?? ''), [
                    \PDO::ATTR_ERRMODE            => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC,
                ]);
            } catch (\PDOException $e) {
                return;
            }
        } else {
            $pdo = $db->getPdo();
            if (!$pdo) return;
        }

        $permitidas = null;
        if ($apenasChaves !== null) {
            $permitidas = [];
            foreach ($apenasChaves as $chave) {
                $chave = (string) $chave;
                if ($chave !== '') {
                    $permitidas[$chave] = true;
                }
            }
            $permitidas['tenant_slug'] = true;
        }

        foreach ($layout as $config_key => $config_value) {
            if ($permitidas !== null && !isset($permitidas[(string) $config_key])) {
                continue;
            }
            try {
                $pdo->prepare(
                    "INSERT INTO config_layout (config_key, config_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)"
                )->execute([$config_key, $config_value]);
            } catch (\PDOException $e) {
                continue;
            }
        }
        // Invalidar cache de layout do tenant para o admin/professor ver módulos atualizados
        LayoutHelper::invalidateCacheDaEscola($escolaId);
    }

    private function renderDetail(int $escolaId, string $section, string $sectionView, array $extraData = []): void
    {
        $escola = $this->getEscolaOrFail($escolaId);
        $layoutConfig = $this->getMergedLayoutConfig($escolaId, $escola);

        $data = array_merge([
            'title'           => $escola['nome'] . ' - Painel Master',
            'page_title'      => $escola['nome'],
            'current_page'    => 'escolas',
            'current_section' => $section,
            'section_view'    => $sectionView,
            'master_nome'     => $_SESSION['master_user_nome'] ?? 'Admin',
            'escola'          => $escola,
            'escola_id'       => $escolaId,
            'layout_config'   => $layoutConfig,
            'flash'           => $this->getFlashMessage(),
            'csrf_token'      => $this->generateCsrfToken(),
        ], $extraData);

        // Requisição do offcanvas (fetch): devolve só o fragmento da seção, sem o layout completo.
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fragment') {
            header('Cache-Control: no-store');
            $this->view('master/escolas/detail/' . $sectionView, $data);
            return;
        }

        $this->viewWithLayout('master', 'master/escolas/detail-layout', $data);
    }

    private function uploadLayoutImage(int $escolaId, string $fieldName): ?string
    {
        $map = [
            'layout_logo_upload'        => 'logo',
            'layout_logo_navbar_upload' => 'logo_navbar',
            'layout_logo_login_upload'  => 'logo_login',
            'layout_logo_1x1_upload'    => 'logo_1x1',
            'layout_logo_white_upload'  => 'logo_white',
            'layout_logo_horizontal_white_upload' => 'logo_horizontal_white',
            'layout_login_cover_upload' => 'login_cover',
        ];
        if (!isset($map[$fieldName])) {
            return null;
        }

        $file = $_FILES[$fieldName] ?? null;
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            return null;
        }

        $maxSize = 10 * 1024 * 1024; // 10 MB (capas de login costumam ser maiores)
        if (($file['size'] ?? 0) > $maxSize) {
            return null;
        }
        $allowedMimes = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeReal = $finfo ? finfo_file($finfo, $file['tmp_name']) : false;
        if ($finfo) {
            finfo_close($finfo);
        }
        if (!$mimeReal || !in_array($mimeReal, $allowedMimes, true)) {
            return null;
        }

        $key = 'escola_' . $escolaId . '_' . $map[$fieldName] . '_' . time() . '.' . $ext;
        $contentType = $file['type'] ?? null;

        if (!class_exists('MediaStorageService')) {
        }

        $config = $this->config;
        $slug = $this->getEscolaSlug($escolaId);
        if ($slug !== '') {
            $config['school'] = array_merge($config['school'] ?? [], ['code' => $slug]);
            $config['tenant'] = array_merge($config['tenant'] ?? [], ['slug' => $slug]);
            $config['media'] = array_merge($config['media'] ?? [], ['tenant_prefix' => true]);
        } else {
            // Escola sem slug: garantir que o upload vá para layout/key (sem prefixo de outro tenant).
            $config['school'] = array_merge($config['school'] ?? [], ['code' => '']);
            $config['tenant'] = array_merge($config['tenant'] ?? [], ['slug' => '']);
            $config['media'] = array_merge($config['media'] ?? [], ['tenant_prefix' => false]);
        }
        // URL pública no domínio da escola (não no master), para login/branding funcionarem sem sessão.
        $escolaRow = $this->getEscolaOrFail($escolaId);
        $dominio = trim((string) ($escolaRow['dominio'] ?? ''));
        if ($dominio !== '') {
            $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || ((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
                || ((string) ($_SERVER['REQUEST_SCHEME'] ?? '') === 'https');
            $protocol = $https ? 'https' : 'http';
            $folder = defined('FOLDER') ? (string) FOLDER : '';
            $config['app'] = array_merge($config['app'] ?? [], [
                'url' => rtrim($protocol . '://' . $dominio . $folder, '/'),
            ]);
        }
        $media = new MediaStorageService($config);

        if (!$media->put('layout', $key, $file['tmp_name'], $contentType)) {
            error_log('MasterEscolaDetailController uploadLayoutImage: put(layout) falhou para escola_id=' . $escolaId . ' field=' . $fieldName . '. Verifique permissões da pasta storage/files no servidor.');
            return null;
        }

        // Layout é sempre local (storage/files/{slug}/layout)
        return $media->getDisplayUrl('layout', $key);
    }

    // ─── Public methods ──────────────────────────────────────────────

    public function visaoGeral($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $pdo = $this->connectTenant($escola);

        $stats = [
            'alunos'      => 0,
            'professores' => 0,
            'admins'      => 0,
            'turmas'      => 0,
            'materias'    => 0,
        ];
        $tenantOk = false;

        if ($pdo) {
            $tenantOk = true;
            try {
                $stats['alunos'] = (int) $pdo->query("SELECT COUNT(*) FROM alunos WHERE ativo = 1")->fetchColumn();
            } catch (\PDOException $e) {}
            try {
                $stats['professores'] = (int) $pdo->query("SELECT COUNT(*) FROM professores WHERE ativo = 1")->fetchColumn();
            } catch (\PDOException $e) {}
            try {
                $stats['admins'] = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE tipo = 'admin_escola'")->fetchColumn();
            } catch (\PDOException $e) {}
            try {
                $stats['turmas'] = (int) $pdo->query("SELECT COUNT(*) FROM turmas WHERE ativo = 1")->fetchColumn();
            } catch (\PDOException $e) {}
            try {
                $stats['materias'] = (int) $pdo->query("SELECT COUNT(*) FROM materias")->fetchColumn();
            } catch (\PDOException $e) {}
        }

        $db = Database::getInstance();
        $migrations = $db->query(
            "SELECT * FROM migrations_escolas WHERE escola_id = ? ORDER BY executed_at DESC",
            [$id]
        )->fetchAll(\PDO::FETCH_ASSOC);

        $this->renderDetail($id, 'visao-geral', 'visao-geral', [
            'stats'      => $stats,
            'tenant_ok'  => $tenantOk,
            'migrations' => $migrations,
        ]);
    }

    /**
     * Gera token e redireciona para o domínio da escola para "entrar como" o usuário (admin, professor ou aluno).
     * GET: escola_id, tipo=admin|professor|aluno, id=(id do usuário na tabela correspondente)
     */
    public function entrarComo()
    {
        $this->requireMaster();
        $escolaId = (int) ($_GET['escola_id'] ?? 0);
        $tipo = trim((string) ($_GET['tipo'] ?? ''));
        $userId = (int) ($_GET['id'] ?? 0);

        if ($escolaId < 1 || $userId < 1 || !in_array($tipo, ['admin', 'professor', 'aluno'], true)) {
            $this->setFlashMessage('Parâmetros inválidos para Entrar como.', 'error');
            header('Location: ' . URL . '/master/escolas');
            exit;
        }

        $secret = $this->config['security']['entra_como_secret'] ?? '';
        if ($secret === '') {
            $this->setFlashMessage('Não foi possível gerar o token. Defina ENTRA_COMO_SECRET no .env (openssl rand -base64 32).', 'error');
            header('Location: ' . URL . '/master/escolas/' . $escolaId . '/detalhes');
            exit;
        }

        $escola = $this->getEscolaOrFail($escolaId);
        $dominio = trim((string) ($escola['dominio'] ?? ''));
        if ($dominio === '') {
            $this->setFlashMessage('Configure o domínio da escola para usar Entrar como.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $escolaId . '/detalhes');
            exit;
        }

        $pdo = $this->connectTenant($escola);
        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $escolaId . '/detalhes');
            exit;
        }

        $user = null;
        try {
            if ($tipo === 'admin') {
                $stmt = $pdo->prepare("SELECT id, nome, email, perfil_admin, avatar_url FROM usuarios WHERE id = ? AND tipo = 'admin_escola' LIMIT 1");
                $stmt->execute([$userId]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($row) {
                    $user = ['id' => (int) $row['id'], 'nome' => $row['nome'], 'email' => $row['email'], 'perfil_admin' => $row['perfil_admin'] ?? 'admin', 'avatar_url' => $row['avatar_url'] ?? null, 'tipo' => 'admin'];
                }
            } elseif ($tipo === 'professor') {
                $stmt = $pdo->prepare("SELECT p.id, p.nome, p.email FROM professores p WHERE p.id = ? AND p.ativo = 1 LIMIT 1");
                $stmt->execute([$userId]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($row) {
                    $user = ['id' => (int) $row['id'], 'nome' => $row['nome'], 'email' => $row['email'], 'tipo' => 'professor'];
                }
            } else {
                $stmt = $pdo->prepare("SELECT a.id, a.nome, a.email, a.ra, a.turma_id, a.serie, t.nome AS turma_nome FROM alunos a LEFT JOIN turmas t ON a.turma_id = t.id WHERE a.id = ? AND a.ativo = 1 LIMIT 1");
                $stmt->execute([$userId]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($row) {
                    $user = ['id' => (int) $row['id'], 'nome' => $row['nome'], 'email' => $row['email'], 'ra' => $row['ra'] ?? '', 'turma_id' => $row['turma_id'], 'turma_nome' => $row['turma_nome'] ?? '', 'serie' => $row['serie'] ?? '', 'tipo' => 'aluno'];
                }
            }
        } catch (\PDOException $e) {
            $this->setFlashMessage('Erro ao buscar usuário.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $escolaId . '/detalhes');
            exit;
        }

        if (!$user) {
            $this->setFlashMessage('Usuário não encontrado.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $escolaId . '/detalhes');
            exit;
        }

        $exp = time() + 300;
        // jti = nonce único; o consumo marca como usado (Redis) para impedir replay do token.
        $jti = bin2hex(random_bytes(16));
        $payload = json_encode(['escola_id' => $escolaId, 'tipo' => $tipo, 'user_id' => $user['id'], 'exp' => $exp, 'jti' => $jti]);
        $sig = hash_hmac('sha256', $payload, $secret, true);
        $token = strtr(base64_encode($payload), '+/', '-_') . '.' . strtr(base64_encode($sig), '+/', '-_');

        // Auditoria: registra qual admin master gerou acesso "Entrar como" e para quem.
        if (!class_exists('Logger')) {
        }
        Logger::info('Master gerou acesso "Entrar como"', [
            'master_user_id' => $_SESSION['master_user_id'] ?? null,
            'master_user_nome' => $_SESSION['master_user_nome'] ?? null,
            'escola_id' => $escolaId,
            'tipo_alvo' => $tipo,
            'user_id_alvo' => (int) $user['id'],
            'jti' => $jti,
            'exp' => $exp,
        ], 'auditoria');

        $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $folder = defined('FOLDER') ? FOLDER : '';
        $base = $protocol . '://' . $dominio . $folder;
        $url = rtrim($base, '/') . '/auth/entrar-como?token=' . rawurlencode($token);
        header('Location: ' . $url);
        exit;
    }

    public function usuarios($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $pdo = $this->connectTenant($escola);

        $perPage = 20;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $filtroBusca = trim((string) ($_GET['busca'] ?? ''));
        $filtroPerfil = trim((string) ($_GET['perfil'] ?? ''));
        $filtroStatus = trim((string) ($_GET['status'] ?? ''));

        $usuarios = [];
        $total = 0;

        if ($pdo) {
            $where = "tipo = 'admin_escola'";
            $params = [];
            if ($filtroBusca !== '') {
                $where .= " AND (nome LIKE ? OR email LIKE ?)";
                $params[] = '%' . $filtroBusca . '%';
                $params[] = '%' . $filtroBusca . '%';
            }
            if ($filtroPerfil !== '') {
                $where .= " AND perfil_admin = ?";
                $params[] = $filtroPerfil;
            }
            if ($filtroStatus === 'ativo') {
                $where .= " AND ativo = 1";
            } elseif ($filtroStatus === 'inativo') {
                $where .= " AND ativo = 0";
            }

            try {
                $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE {$where}");
                $stmtCount->execute($params);
                $total = (int) $stmtCount->fetchColumn();
            } catch (\PDOException $e) {}

            $offset = ($page - 1) * $perPage;
            $ultimoAcessoSql = 'NULL AS ultimo_acesso';
            $partesUltimoAcesso = [];
            try {
                if ($pdo->query("SHOW TABLES LIKE 'logs_auditoria'")->fetchColumn()) {
                    $partesUltimoAcesso[] = "(SELECT MAX(a.created_at) FROM logs_auditoria a
                        WHERE a.user_id = usuarios.id
                          AND a.action = 'LOGIN'
                          AND a.user_role IN ('admin', 'admin_escola'))";
                }
            } catch (\PDOException $e) {
            }
            try {
                if ($pdo->query("SHOW TABLES LIKE 'sessoes'")->fetchColumn()) {
                    $partesUltimoAcesso[] = '(SELECT MAX(s.created_at) FROM sessoes s WHERE s.usuario_id = usuarios.id)';
                }
            } catch (\PDOException $e) {
            }
            if ($partesUltimoAcesso !== []) {
                $ultimoAcessoSql = (count($partesUltimoAcesso) === 1
                    ? $partesUltimoAcesso[0]
                    : 'COALESCE(' . implode(', ', $partesUltimoAcesso) . ')')
                    . ' AS ultimo_acesso';
            }
            try {
                $stmt = $pdo->prepare(
                    "SELECT id, nome, email, perfil_admin, ativo, created_at, {$ultimoAcessoSql}
                     FROM usuarios WHERE {$where}
                     ORDER BY nome
                     LIMIT {$perPage} OFFSET {$offset}"
                );
                $stmt->execute($params);
                $usuarios = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e) {}
        }

        $totalPages = max(1, (int) ceil($total / $perPage));

        $this->renderDetail($id, 'usuarios', 'usuarios', [
            'usuarios'      => $usuarios,
            'total'         => $total,
            'page'          => $page,
            'total_pages'   => $totalPages,
            'filtro_busca'  => $filtroBusca,
            'filtro_perfil' => $filtroPerfil,
            'filtro_status' => $filtroStatus,
        ]);
    }

    /**
     * Lista professores da escola com botão "Entrar como".
     */
    public function professores($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $pdo = $this->connectTenant($escola);

        $perPage = 20;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $filtroBusca = trim((string) ($_GET['busca'] ?? ''));
        $filtroStatus = trim((string) ($_GET['status'] ?? ''));
        if (!in_array($filtroStatus, ['', 'ativo', 'inativo'], true)) {
            $filtroStatus = '';
        }

        $professores = [];
        $total = 0;
        $creditosDisponiveis = false;

        if ($pdo) {
            try {
                $creditosDisponiveis = (bool) $pdo->query("SHOW TABLES LIKE 'carteira_usuarios'")->fetchColumn();
            } catch (\PDOException $e) {
                $creditosDisponiveis = false;
            }

            $where = '1=1';
            $params = [];
            if ($filtroStatus === 'ativo') {
                $where .= ' AND p.ativo = 1';
            } elseif ($filtroStatus === 'inativo') {
                $where .= ' AND p.ativo = 0';
            }
            if ($filtroBusca !== '') {
                $where .= ' AND (p.nome LIKE ? OR p.email LIKE ?)';
                $like = '%' . $filtroBusca . '%';
                $params[] = $like;
                $params[] = $like;
            }

            try {
                $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM professores p WHERE {$where}");
                $stmtCount->execute($params);
                $total = (int) $stmtCount->fetchColumn();
            } catch (\PDOException $e) {
            }

            $offset = ($page - 1) * $perPage;
            $select = 'p.id, p.nome, p.email, p.ativo';
            $join = '';
            if ($creditosDisponiveis) {
                $select .= ', COALESCE(cu.saldo, 0) AS saldo_creditos';
                $join = "LEFT JOIN carteira_usuarios cu ON cu.user_type = 'professor' AND cu.user_id = p.id";
            }
            try {
                $stmt = $pdo->prepare(
                    "SELECT {$select} FROM professores p {$join}
                     WHERE {$where}
                     ORDER BY p.nome
                     LIMIT {$perPage} OFFSET {$offset}"
                );
                $stmt->execute($params);
                $professores = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e) {
            }
        }

        $totalPages = max(1, (int) ceil($total / $perPage));
        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $this->renderDetail($id, 'professores', 'professores', [
            'professores' => $professores,
            'total' => $total,
            'page' => $page,
            'total_pages' => $totalPages,
            'filtro_busca' => $filtroBusca,
            'filtro_status' => $filtroStatus,
            'creditos_disponiveis' => $creditosDisponiveis,
        ]);
    }

    public function professorCreditarTudicoins($id, $professorId)
    {
        $this->requireMaster();
        $id = (int) $id;
        $professorId = (int) $professorId;
        $voltar = URL . '/master/escolas/' . $id . '/professores';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . $voltar);
            exit;
        }
        $this->getEscolaOrFail($id);
        $valor = CreditosDecimalHelper::parsePost($_POST['valor'] ?? 0);
        if ($valor <= 0 || $valor > 100000) {
            $this->setFlashMessage('Informe um valor de TudiCoins maior que zero (máx. 100.000).', 'error');
            header('Location: ' . $voltar);
            exit;
        }

        $pdo = $this->getTenantPdo($id);
        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            header('Location: ' . $voltar);
            exit;
        }

        try {
            $st = $pdo->prepare('SELECT id, nome FROM professores WHERE id = ? LIMIT 1');
            $st->execute([$professorId]);
            $professor = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$professor) {
                $this->setFlashMessage('Professor não encontrado nesta escola.', 'error');
                header('Location: ' . $voltar);
                exit;
            }
            $nome = trim((string) ($professor['nome'] ?? 'Professor'));
            $obs = 'Cortesia Master para ' . $nome . '.';
            $this->creditarCortesiaUsuario($pdo, 'professor', $professorId, $valor, $obs);
        } catch (\Throwable $e) {
            $this->setFlashMessage('Erro ao creditar TudiCoins: ' . $e->getMessage(), 'error');
            header('Location: ' . $voltar);
            exit;
        }

        $this->setFlashMessage(
            sprintf(
                '%s creditados para %s.',
                CreditosDecimalHelper::formatDisplay($valor),
                $nome
            ),
            'success'
        );
        header('Location: ' . $voltar);
        exit;
    }

    public function professorAtualizarAcesso($id, $professorId): void
    {
        $this->salvarAcessoPessoa((int) $id, (int) $professorId, 'professores');
    }

    public function alunoAtualizarAcesso($id, $alunoId): void
    {
        $this->salvarAcessoPessoa((int) $id, (int) $alunoId, 'alunos');
    }

    private function salvarAcessoPessoa(int $escolaId, int $pessoaId, string $tabela): void
    {
        $this->requireMaster();
        if (!in_array($tabela, ['professores', 'alunos'], true)) {
            $this->setFlashMessage('Dados inválidos.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $escolaId . '/detalhes');
            exit;
        }
        $voltar = $this->urlListaAcesso($escolaId, $tabela);
        $rotulo = $tabela === 'professores' ? 'Professor' : 'Aluno';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . $voltar);
            exit;
        }
        $this->getEscolaOrFail($escolaId);
        $pdo = $this->getTenantPdo($escolaId);
        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            header('Location: ' . $voltar);
            exit;
        }
        if ($pessoaId <= 0) {
            $this->setFlashMessage($rotulo . ' não encontrado nesta escola.', 'error');
            header('Location: ' . $voltar);
            exit;
        }

        $email = trim((string) ($_POST['email'] ?? ''));
        $senha = trim((string) ($_POST['senha'] ?? ''));
        $erro = $this->validarEmailSenhaAcesso($tabela, $email, $senha);
        if ($erro !== null) {
            $this->setFlashMessage($erro, 'error');
            header('Location: ' . $voltar);
            exit;
        }

        try {
            $temApelido = false;
            $colunas = 'id, email';
            if ($tabela === 'alunos' && $pdo->query("SHOW COLUMNS FROM alunos LIKE 'nickname'")->fetch(\PDO::FETCH_ASSOC)) {
                $temApelido = true;
                $colunas .= ', nickname';
            }
            $st = $pdo->prepare("SELECT {$colunas} FROM {$tabela} WHERE id = :id LIMIT 1");
            $st->execute(['id' => $pessoaId]);
            $pessoa = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$pessoa) {
                $this->setFlashMessage($rotulo . ' não encontrado nesta escola.', 'error');
                header('Location: ' . $voltar);
                exit;
            }
            if ($email !== '') {
                $dup = $pdo->prepare("SELECT id FROM {$tabela} WHERE email = :email AND id != :id LIMIT 1");
                $dup->execute(['email' => $email, 'id' => $pessoaId]);
                if ($dup->fetchColumn()) {
                    $this->setFlashMessage('Este e-mail já está em uso.', 'error');
                    header('Location: ' . $voltar);
                    exit;
                }
            }

            $apelidoAtual = trim((string) ($pessoa['nickname'] ?? ''));
            $apelidoInformado = trim((string) ($_POST['nickname'] ?? ''));
            $apelidoFinal = $apelidoInformado !== '' ? $apelidoInformado : $apelidoAtual;
            $alterarApelido = $temApelido && $apelidoInformado !== '' && $apelidoInformado !== $apelidoAtual;
            if ($alterarApelido && (strlen($apelidoInformado) < 3 || strlen($apelidoInformado) > 60 || preg_match('/\s/', $apelidoInformado))) {
                $this->setFlashMessage('O apelido deve ter de 3 a 60 caracteres, sem espaço.', 'error');
                header('Location: ' . $voltar);
                exit;
            }
            if ($tabela === 'alunos' && $senha !== '' && $temApelido && $apelidoFinal === '') {
                $this->setFlashMessage('Para definir a senha, informe também o apelido de login.', 'error');
                header('Location: ' . $voltar);
                exit;
            }
            if ($alterarApelido) {
                $dupApelido = $pdo->prepare('SELECT id FROM alunos WHERE nickname = :nickname AND id != :id LIMIT 1');
                $dupApelido->execute(['nickname' => $apelidoInformado, 'id' => $pessoaId]);
                if ($dupApelido->fetchColumn()) {
                    $this->setFlashMessage('Este apelido já está em uso.', 'error');
                    header('Location: ' . $voltar);
                    exit;
                }
            }

            $sql = "UPDATE {$tabela} SET email = :email";
            $params = [
                'email' => $email === '' ? null : $email,
                'id' => $pessoaId,
            ];
            if ($alterarApelido) {
                $sql .= ', nickname = :nickname';
                $params['nickname'] = $apelidoInformado;
            }
            if ($senha !== '') {
                $sql .= ', senha_hash = :senha_hash';
                $params['senha_hash'] = password_hash($senha, PASSWORD_DEFAULT);
                if ($tabela === 'alunos' && (!$temApelido || $apelidoFinal !== '')) {
                    $coluna = $pdo->query("SHOW COLUMNS FROM alunos LIKE 'primeiro\\_acesso'")->fetch(\PDO::FETCH_ASSOC);
                    if ($coluna) {
                        $sql .= ', primeiro_acesso = 0';
                    }
                }
            }
            $sql .= ' WHERE id = :id';
            $upd = $pdo->prepare($sql);
            $upd->execute($params);

            $emailAlterado = trim((string) ($pessoa['email'] ?? '')) !== $email;
            $senhaAlterada = $senha !== '';
            Logger::info('Master alterou e-mail ou senha', [
                'escola_id' => $escolaId,
                'tabela' => $tabela,
                'pessoa_id' => $pessoaId,
                'email_alterado' => $emailAlterado,
                'senha_alterada' => $senhaAlterada,
                'apelido_alterado' => $alterarApelido,
            ], 'auth');
            $avisos = [];
            if ($emailAlterado) {
                $avisos[] = 'E-mail atualizado';
            }
            if ($alterarApelido) {
                $avisos[] = 'Apelido atualizado';
            }
            if ($senhaAlterada) {
                $avisos[] = 'Senha definida';
            }
            $this->setFlashMessage($avisos === [] ? 'Nada foi alterado.' : implode('. ', $avisos) . '.', 'success');
        } catch (\Throwable $e) {
            Logger::error('Falha ao atualizar acesso no master: ' . $e->getMessage(), [
                'escola_id' => $escolaId,
                'tabela' => $tabela,
                'pessoa_id' => $pessoaId,
            ], 'auth');
            $this->setFlashMessage('Não foi possível salvar. Tente novamente.', 'error');
        }

        header('Location: ' . $voltar);
        exit;
    }

    private function validarEmailSenhaAcesso(string $tabela, string $email, string $senha): ?string
    {
        if ($tabela === 'professores' && $email === '') {
            return 'Informe o e-mail do professor.';
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'E-mail inválido.';
        }
        if ($senha !== '' && strlen($senha) < 6) {
            return 'A senha deve ter no mínimo 6 caracteres.';
        }
        if (strlen($senha) > 128) {
            return 'A senha deve ter no máximo 128 caracteres.';
        }
        return null;
    }

    private function urlListaAcesso(int $escolaId, string $tabela): string
    {
        $base = URL . '/master/escolas/' . $escolaId . '/' . $tabela;
        $chaves = $tabela === 'professores'
            ? ['busca', 'status', 'page']
            : ['nome', 'turma_id', 'creditos_ordem', 'page'];
        $query = [];
        foreach ($chaves as $chave) {
            $valor = trim((string) ($_POST[$chave] ?? ''));
            if ($valor === '' || ($chave === 'turma_id' && $valor === '0')) {
                continue;
            }
            if ($chave === 'page' || $chave === 'turma_id') {
                $numero = (int) $valor;
                if ($numero > 0) {
                    $query[$chave] = $numero;
                }
                continue;
            }
            if ($chave === 'status' && !in_array($valor, ['ativo', 'inativo'], true)) {
                continue;
            }
            if ($chave === 'creditos_ordem' && !in_array($valor, ['maior', 'menor'], true)) {
                continue;
            }
            $query[$chave] = function_exists('mb_substr') ? mb_substr($valor, 0, 120) : substr($valor, 0, 120);
        }

        return $query === [] ? $base : $base . '?' . http_build_query($query);
    }

    public function alunos($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $pdo = $this->connectTenant($escola);

        $perPage = 20;
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $filtroNome = trim((string) ($_GET['nome'] ?? ''));
        $filtroTurma = (int) ($_GET['turma_id'] ?? 0);
        $filtroCreditosOrdem = trim((string) ($_GET['creditos_ordem'] ?? ''));

        $turmas = [];
        $alunos = [];
        $total = 0;
        $creditosDisponiveis = false;

        if ($pdo) {
            try {
                $turmas = $pdo->query("SELECT id, nome FROM turmas WHERE ativo = 1 ORDER BY nome")->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e) {}
            try {
                $creditosDisponiveis = (bool) $pdo->query("SHOW TABLES LIKE 'carteira_usuarios'")->fetchColumn();
            } catch (\PDOException $e) {
                $creditosDisponiveis = false;
            }

            $where = "a.ativo = 1";
            $params = [];
            if ($filtroNome !== '') {
                $where .= " AND a.nome LIKE ?";
                $params[] = '%' . $filtroNome . '%';
            }
            if ($filtroTurma > 0) {
                $where .= " AND a.turma_id = ?";
                $params[] = $filtroTurma;
            }

            try {
                $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM alunos a WHERE {$where}");
                $stmtCount->execute($params);
                $total = (int) $stmtCount->fetchColumn();
            } catch (\PDOException $e) {}

            $offset = ($page - 1) * $perPage;
            try {
                $orderBy = "a.nome";
                if ($creditosDisponiveis && $filtroCreditosOrdem === 'maior') {
                    $orderBy = "saldo_creditos DESC, a.nome";
                } elseif ($creditosDisponiveis && $filtroCreditosOrdem === 'menor') {
                    $orderBy = "saldo_creditos ASC, a.nome";
                }
                $creditosJoin = $creditosDisponiveis
                    ? "LEFT JOIN carteira_usuarios cu ON cu.user_type = 'aluno' AND cu.user_id = a.id"
                    : "";
                $creditosSelect = $creditosDisponiveis
                    ? "COALESCE(cu.saldo, 0)"
                    : "0";
                $apelidoSelect = '';
                try {
                    if ($pdo->query("SHOW COLUMNS FROM alunos LIKE 'nickname'")->fetch(\PDO::FETCH_ASSOC)) {
                        $apelidoSelect = ', a.nickname';
                    }
                } catch (\PDOException $e) {
                }
                $stmt = $pdo->prepare(
                    "SELECT a.id, a.nome, a.email, a.ra, t.nome AS turma_nome{$apelidoSelect},
                            {$creditosSelect} AS saldo_creditos
                     FROM alunos a
                     LEFT JOIN turmas t ON a.turma_id = t.id
                     {$creditosJoin}
                     WHERE {$where}
                     ORDER BY {$orderBy}
                     LIMIT {$perPage} OFFSET {$offset}"
                );
                $stmt->execute($params);
                $alunos = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e) {}
        }

        $totalPages = max(1, (int) ceil($total / $perPage));

        $this->renderDetail($id, 'alunos', 'alunos', [
            'alunos'       => $alunos,
            'turmas'       => $turmas,
            'total'        => $total,
            'page'         => $page,
            'total_pages'  => $totalPages,
            'filtro_nome'  => $filtroNome,
            'filtro_turma' => $filtroTurma,
            'filtro_creditos_ordem' => $filtroCreditosOrdem,
            'creditos_disponiveis' => $creditosDisponiveis,
        ]);
    }

    public function usuarioStore($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/usuarios');
            exit;
        }
        $escola = $this->getEscolaOrFail($id);
        $pdo = $this->connectTenant($escola);

        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/usuarios');
            exit;
        }

        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $senha = $_POST['senha'] ?? '';
        $perfisValidos = ['dev', 'diretor', 'coordenador', 'secretaria'];
        $perfilAdmin = trim($_POST['perfil_admin'] ?? 'coordenador');
        if (!in_array($perfilAdmin, $perfisValidos, true)) {
            $perfilAdmin = 'coordenador';
        }

        if ($nome === '' || $email === '' || $senha === '') {
            $this->setFlashMessage('Preencha todos os campos obrigatórios.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/usuarios');
            exit;
        }

        try {
            $stmt = $pdo->prepare(
                "INSERT INTO usuarios (tipo, perfil_admin, nome, email, senha_hash, ativo)
                 VALUES ('admin_escola', ?, ?, ?, ?, 1)"
            );
            $stmt->execute([$perfilAdmin, $nome, $email, password_hash($senha, PASSWORD_DEFAULT)]);
            $this->setFlashMessage('Usuário criado com sucesso.', 'success');
        } catch (\PDOException $e) {
            $this->setFlashMessage('Erro ao criar usuário: ' . $e->getMessage(), 'error');
        }

        header('Location: ' . URL . '/master/escolas/' . $id . '/usuarios');
        exit;
    }

    public function usuarioUpdate($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/usuarios');
            exit;
        }
        $escola = $this->getEscolaOrFail($id);
        $pdo = $this->connectTenant($escola);

        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/usuarios');
            exit;
        }

        $usuarioId = (int) ($_POST['usuario_id'] ?? 0);
        $nome = trim($_POST['nome'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $perfilAdmin = trim($_POST['perfil_admin'] ?? 'admin');
        $ativo = isset($_POST['ativo']) && $_POST['ativo'] === '1' ? 1 : 0;
        $senha = $_POST['senha'] ?? '';

        if ($usuarioId <= 0 || $nome === '' || $email === '') {
            $this->setFlashMessage('Dados inválidos.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/usuarios');
            exit;
        }

        try {
            $stmt = $pdo->prepare(
                "UPDATE usuarios SET nome = ?, email = ?, perfil_admin = ?, ativo = ? WHERE id = ? AND tipo = 'admin_escola'"
            );
            $stmt->execute([$nome, $email, $perfilAdmin, $ativo, $usuarioId]);

            if ($senha !== '') {
                $stmt = $pdo->prepare("UPDATE usuarios SET senha_hash = ? WHERE id = ?");
                $stmt->execute([password_hash($senha, PASSWORD_DEFAULT), $usuarioId]);
            }

            $this->setFlashMessage('Usuário atualizado com sucesso.', 'success');
        } catch (\PDOException $e) {
            $this->setFlashMessage('Erro ao atualizar usuário: ' . $e->getMessage(), 'error');
        }

        header('Location: ' . URL . '/master/escolas/' . $id . '/usuarios');
        exit;
    }

    public function modulos($id)
    {
        $this->requireMaster();
        $id = (int) $id;

        $this->renderDetail($id, 'modulos', 'modulos', [
            'modulos_catalogo'     => $this->getModulosCatalogo(),
            'release_channels'     => self::$RELEASE_CHANNEL_VALUES,
            'release_catalog'      => $this->getReleaseCatalog(),
        ]);
    }

    public function modulosSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/modulos');
            exit;
        }
        $this->getEscolaOrFail($id);

        $senhaConfirmacao = (string) ($_POST['confirm_senha'] ?? '');
        $masterUser = Database::getInstance()->query(
            "SELECT senha_hash FROM usuarios_master WHERE id = ? AND ativo = 1",
            [$_SESSION[self::SESSION_MASTER_USER_ID] ?? 0]
        )->fetch(\PDO::FETCH_ASSOC);
        if (!$masterUser || !password_verify($senhaConfirmacao, $masterUser['senha_hash'])) {
            $this->setFlashMessage('Senha incorreta. Nenhuma alteração de módulos foi salva.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/modulos');
            exit;
        }

        $modules = $_POST['modules'] ?? [];
        if (!class_exists('ModuloCatalogo', false)) {
        }
        $config = ModuloCatalogo::configFromPost(
            is_array($modules) ? $modules : [],
            self::$MODULE_VALID_VALUES,
            $this->getEscolaSlug($id)
        );

        $layoutAtual = $this->getLayoutConfig($id);
        $tudicoinsOn = (($layoutAtual['creditos_habilitado'] ?? '0') === '1')
            || (($config['creditos_habilitado'] ?? '') === '1');
        if (!$tudicoinsOn) {
            foreach (CreditosModuleRegistry::getFeatureModulesQueExigemTudiCoins() as $fm) {
                $config['module_' . $fm] = '0';
            }
        }

        // Controle de rollout por escola (canário).
        $releaseChannel = strtolower(trim((string) ($_POST['release_channel'] ?? 'stable')));
        if (!in_array($releaseChannel, self::$RELEASE_CHANNEL_VALUES, true)) {
            $releaseChannel = 'stable';
        }
        $releaseVersionManual = trim((string) ($_POST['release_version_manual'] ?? ''));
        $releaseVersionSelect = trim((string) ($_POST['release_version_select'] ?? ''));
        $releaseVersion = $releaseVersionManual !== '' ? $releaseVersionManual : $releaseVersionSelect;
        $releaseVersion = substr($releaseVersion, 0, 120);
        $releaseFlagsRaw = trim((string) ($_POST['release_flags'] ?? ''));
        $releaseFlags = [];
        if ($releaseFlagsRaw !== '') {
            foreach (preg_split('/[\s,;]+/', $releaseFlagsRaw) ?: [] as $flag) {
                $flag = strtolower(trim((string) $flag));
                if ($flag !== '' && preg_match('/^[a-z0-9_\-\.]{2,64}$/', $flag) === 1) {
                    $releaseFlags[$flag] = true;
                }
            }
        }
        $config['release_channel'] = $releaseChannel;
        $config['release_version'] = $releaseVersion;
        $config['release_flags'] = implode(',', array_keys($releaseFlags));

        $this->setLayoutConfig($id, $config);
        $this->syncLayoutToTenant($id, array_keys($config));

        $this->setFlashMessage('Módulos e release salvos com sucesso.', 'success');
        header('Location: ' . URL . '/master/escolas/' . $id . '/modulos');
        exit;
    }

    /**
     * Exporta a configuração da escola (config_escolas_layout) em JSON para uso em outra escola.
     */
    public function exportarConfigJson($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $config = $this->getLayoutConfig($id);
        $slug = $this->getEscolaSlug($id);
        $payload = [
            'escola_id'    => $id,
            'escola_nome'  => $escola['nome'] ?? '',
            'slug'         => $slug,
            'exportado_em' => date('Y-m-d H:i:s'),
            'config'       => $config,
        ];
        $filename = 'config-escola-' . preg_replace('/[^a-z0-9_-]/i', '-', $slug) . '.json';
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    /**
     * Importa configuração a partir de um JSON (exportado de outra escola).
     * POST: json_config (string JSON) ou arquivo enviado. Aplica em this escola (id).
     */
    public function importarConfigJson($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/layout');
            exit;
        }
        $this->getEscolaOrFail($id);

        $raw = trim((string) ($_POST['json_config'] ?? ''));
        if ($raw === '' && !empty($_FILES['json_file']['tmp_name']) && is_uploaded_file($_FILES['json_file']['tmp_name'])) {
            $raw = file_get_contents($_FILES['json_file']['tmp_name']);
            $raw = is_string($raw) ? trim($raw) : '';
        }
        if ($raw === '') {
            $this->setFlashMessage('Envie o JSON (cole no campo ou anexe o arquivo).', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/layout');
            exit;
        }

        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['config']) || !is_array($data['config'])) {
            $this->setFlashMessage('JSON inválido. Use um arquivo exportado pelo Master (Exportar configuração).', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/layout');
            exit;
        }

        $config = [];
        foreach ($data['config'] as $key => $value) {
            if (is_string($key) && $key !== '' && strlen($key) <= 128) {
                $config[$key] = is_scalar($value) ? (string) $value : json_encode($value);
            }
        }
        if (empty($config)) {
            $this->setFlashMessage('Nenhuma chave de configuração válida no JSON.', 'warning');
            header('Location: ' . URL . '/master/escolas/' . $id . '/layout');
            exit;
        }

        $this->setLayoutConfig($id, $config);
        $this->syncLayoutToTenant($id);
        $this->setFlashMessage('Configuração importada com sucesso (' . count($config) . ' chaves).', 'success');
        header('Location: ' . URL . '/master/escolas/' . $id . '/layout');
        exit;
    }

    public function creditos($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $layoutConfig = $this->getMergedLayoutConfig($id, $escola);
        $labels = CreditosModuleRegistry::getModuleLabels();
        $precosGlobais = [];
        try {
            $db = Database::getInstance();
            $rows = $db->query("SELECT modulo_key, creditos FROM modulos_preco_creditos WHERE ativo = 1")->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($rows as $r) {
                $precosGlobais[$r['modulo_key']] = round((float) $r['creditos'], 4);
            }
        } catch (\PDOException $e) {
            // Tabela master pode não existir
        }
        $catalogoTabelas = [];
        $catalogoPacotes = [];
        $vinculoTabelaId = null;
        $vinculoPacoteIds = [];
        $catalogoDisponivel = false;

        try {
            $dbMaster = Database::getInstance();
            try {
                $catalogoTabelas = $dbMaster->fetchAll(
                    'SELECT id, nome, ativo, padrao FROM creditos_tabela_custo ORDER BY padrao DESC, nome'
                );
            } catch (\Throwable $e) {
                $catalogoTabelas = $dbMaster->fetchAll(
                    'SELECT id, nome, ativo FROM creditos_tabela_custo ORDER BY nome'
                );
            }
            $catalogoPacotes = $dbMaster->fetchAll(
                'SELECT id, nome, creditos, valor_centavos, ativo FROM creditos_pacotes_catalogo ORDER BY nome'
            );
            $vinculo = $dbMaster->fetch(
                'SELECT tabela_custo_id FROM escolas_creditos_vinculo WHERE escola_id = ?',
                [$id]
            );
            $vinculoTabelaId = $vinculo ? (int) ($vinculo['tabela_custo_id'] ?? 0) : null;
            if ($vinculoTabelaId !== null && $vinculoTabelaId <= 0) {
                $vinculoTabelaId = null;
            }
            $vinculoPacoteIds = array_map(
                static fn ($r) => (int) $r['catalogo_pacote_id'],
                $dbMaster->fetchAll('SELECT catalogo_pacote_id FROM escolas_creditos_pacotes WHERE escola_id = ?', [$id])
            );
            $catalogoDisponivel = true;
        } catch (\Throwable $e) {
            // Migration 051 pode não ter rodado no master
            $catalogoDisponivel = false;
        }

        $tenantPdo = $this->getTenantPdo($id);
        $resumo = $tenantPdo ? MasterEscolaTudiCoinsResumoService::carregar($tenantPdo) : null;

        $planosDisponivel = MasterPlanoEscolaService::disponivel();
        $planosAtivos = [];
        $planoAtual = null;
        $planoHistorico = [];
        if ($planosDisponivel) {
            try {
                $planosAtivos = MasterPlanoEscolaService::listar(true);
                $planoAtual = MasterPlanoEscolaService::atual($id);
                $planoHistorico = MasterPlanoEscolaService::historico($id);
            } catch (\Throwable $e) {
                $planosDisponivel = false;
            }
        }

        $cortesiaMasterOk = MasterCortesiaTudiCoinsService::masterDisponivel();
        $cortesiaTenantOk = MasterCortesiaTudiCoinsService::tenantDisponivel($tenantPdo);
        $cortesias = [];
        if ($cortesiaMasterOk) {
            try {
                $cortesias = MasterCortesiaTudiCoinsService::listar($id, $tenantPdo);
            } catch (\Throwable $e) {
                $cortesiaMasterOk = false;
            }
        }

        $modulosPorGrupo = [];
        foreach (CreditosModuleRegistry::getModuleKeys() as $mk) {
            $modulosPorGrupo[CreditosModuleRegistry::getGrupo($mk)][$mk] = CreditosModuleRegistry::getLabel($mk);
        }

        $this->renderDetail($id, 'creditos', 'creditos', [
            'layout_config'         => $layoutConfig,
            'creditos_labels'       => $labels,
            'precos_globais'        => $precosGlobais,
            'catalogo_tabelas'      => $catalogoTabelas,
            'catalogo_pacotes'      => $catalogoPacotes,
            'vinculo_tabela_id'     => $vinculoTabelaId,
            'vinculo_pacote_ids'    => $vinculoPacoteIds,
            'catalogo_disponivel'   => $catalogoDisponivel,
            'resumo'                => $resumo,
            'tenant_conectado'      => $tenantPdo !== null,
            'planos_disponivel'     => $planosDisponivel,
            'planos_ativos'         => $planosAtivos,
            'plano_atual'           => $planoAtual,
            'plano_historico'       => $planoHistorico,
            'cortesia_master_ok'    => $cortesiaMasterOk,
            'cortesia_tenant_ok'    => $cortesiaTenantOk,
            'cortesias'             => $cortesias,
            'modulos_por_grupo'     => $modulosPorGrupo,
        ]);
    }

    public function creditosCatalogoVinculosSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/creditos#catalogo-vinculos');
            exit;
        }
        $this->getEscolaOrFail($id);

        $db = Database::getInstance();
        try {
            $idsPacotesValidos = array_map(
                static fn ($r) => (int) $r['id'],
                $db->fetchAll('SELECT id FROM creditos_pacotes_catalogo')
            );
            $idsTabelasValidas = array_map(
                static fn ($r) => (int) $r['id'],
                $db->fetchAll('SELECT id FROM creditos_tabela_custo')
            );
        } catch (\Throwable $e) {
            $this->setFlashMessage('Catálogo Master indisponível. Rode a migration 051_creditos_catalogos_master.sql antes de vincular.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/creditos#catalogo-vinculos');
            exit;
        }

        $tid = (int) ($_POST['tabela_custo_id'] ?? 0);
        $tabelaId = ($tid > 0 && in_array($tid, $idsTabelasValidas, true)) ? $tid : null;

        $pacRaw = $_POST['pacotes_catalogo'] ?? [];
        $pacIds = is_array($pacRaw) ? array_values(array_filter(array_map('intval', $pacRaw), static fn ($v) => $v > 0)) : [];
        $pacIds = array_values(array_intersect($pacIds, $idsPacotesValidos));
        // Planos saíram da UI: preserva vínculos existentes para não apagar ao salvar pacotes/tabela.
        $plIds = array_map(
            static fn ($r) => (int) $r['catalogo_plano_id'],
            $db->fetchAll('SELECT catalogo_plano_id FROM escolas_creditos_planos WHERE escola_id = ?', [$id])
        );

        $vinculosAnterioresPac = $db->fetchAll('SELECT catalogo_pacote_id FROM escolas_creditos_pacotes WHERE escola_id = ?', [$id]);
        $tinhaVinculos = $vinculosAnterioresPac !== [];
        $confirmClear = (string) ($_POST['confirm_clear_vinculos'] ?? '') === '1';
        if ($tinhaVinculos && $pacIds === [] && !$confirmClear) {
            $this->setFlashMessage('Para remover todos os pacotes vinculados, confirme a limpeza no formulário.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/creditos#catalogo-vinculos');
            exit;
        }

        try {
            \App\Services\MasterCreditosCatalogoSyncService::salvarVinculos($id, $tabelaId, $pacIds, $plIds);
            $res = \App\Services\MasterCreditosCatalogoSyncService::sincronizarTenant($id);
            if (!empty($res['layout_patch']) && is_array($res['layout_patch'])) {
                $this->setLayoutConfig($id, $res['layout_patch']);
                $this->syncLayoutToTenant($id, array_keys($res['layout_patch']));
            }
            if (!empty($res['errors'])) {
                $this->setFlashMessage('Vínculos salvos. Avisos: ' . implode(' ', $res['errors']), 'error');
            } else {
                $this->setFlashMessage('Catálogos vinculados e banco da escola sincronizado.', 'success');
            }
        } catch (\Throwable $e) {
            $this->setFlashMessage('Erro ao sincronizar: ' . $e->getMessage(), 'error');
        }
        header('Location: ' . URL . '/master/escolas/' . $id . '/creditos#catalogo-vinculos');
        exit;
    }

    /**
     * Refaz a cota mensal (aluno, professor, admin, escola) no banco da escola. Saldo comprado e lotes de cortesia não mudam.
     *
     * @param array<string,mixed> $layoutConfig
     * @return array{alunos:int,professores:int,admins:int,escola:int}
     * @throws \Throwable
     */
    private function renovarCotaMensalEscola(\PDO $pdo, array $layoutConfig): array
    {
        $creditosMensalAluno = max(0, (float) ($layoutConfig['creditos_mensal_aluno'] ?? 0));
        $creditosMensalProfessor = max(0, (float) ($layoutConfig['creditos_mensal_professor'] ?? 0));
        $creditosMensalAdmin = max(0, (float) ($layoutConfig['creditos_mensal_admin'] ?? 0));
        $creditosMensalEscola = max(0, (float) ($layoutConfig['creditos_mensal_escola'] ?? 0));
        $modoPool = ($layoutConfig['creditos_modo_pool_escola'] ?? '0') === '1';

        try {
            $pdo->beginTransaction();
            $this->ensureTenantWalletColumns($pdo);
            $idsAdmins = $pdo->query(
                "SELECT id FROM usuarios WHERE ativo = 1 AND tipo IN ('admin','admin_escola')"
            )->fetchAll(\PDO::FETCH_COLUMN);
            if ($modoPool) {
                $qAlunos = (int) $pdo->query('SELECT COUNT(*) FROM alunos WHERE ativo = 1')->fetchColumn();
                $qProfs = (int) $pdo->query('SELECT COUNT(*) FROM professores WHERE ativo = 1')->fetchColumn();
                $qAdmins = count($idsAdmins);
                $cotaPool = round(
                    ($qAlunos * $creditosMensalAluno)
                    + ($qProfs * $creditosMensalProfessor)
                    + ($qAdmins * $creditosMensalAdmin)
                    + $creditosMensalEscola,
                    4
                );
                $renovadaEscola = $this->renovarSaldoEscolaUsuarios(
                    $pdo,
                    'escola',
                    null,
                    $cotaPool,
                    \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID
                );
                $renovadosAlunos = $qAlunos;
                $renovadosProfessores = $qProfs;
                $renovadosAdmins = $qAdmins;
            } else {
                $renovadosAlunos = $this->renovarSaldoEscolaUsuarios($pdo, 'aluno', 'alunos', $creditosMensalAluno);
                $renovadosProfessores = $this->renovarSaldoEscolaUsuarios($pdo, 'professor', 'professores', $creditosMensalProfessor);
                $renovadosAdmins = $this->renovarSaldoEscolaUsuarios(
                    $pdo,
                    'admin',
                    null,
                    $creditosMensalAdmin,
                    null,
                    $idsAdmins
                );
                $renovadaEscola = $this->renovarSaldoEscolaUsuarios(
                    $pdo,
                    'escola',
                    null,
                    $creditosMensalEscola,
                    \App\Core\CreditosModuleRegistry::ESCOLA_CARTEIRA_USER_ID
                );
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return [
            'alunos' => $renovadosAlunos,
            'professores' => $renovadosProfessores,
            'admins' => $renovadosAdmins,
            'escola' => $renovadaEscola,
        ];
    }

    public function creditosRenovarTodos($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
            exit;
        }
        $escola = $this->getEscolaOrFail($id);
        $layoutConfig = $this->getMergedLayoutConfig($id, $escola);

        $pdo = $this->getTenantPdo($id);
        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
            exit;
        }

        try {
            $r = $this->renovarCotaMensalEscola($pdo, $layoutConfig);
        } catch (\Throwable $e) {
            $this->setFlashMessage('Erro ao renovar créditos: ' . $e->getMessage(), 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
            exit;
        }

        $this->setFlashMessage(
            sprintf(
                'Renovação concluída. Alunos: %d. Professores: %d. Admins: %d. Escola: %s. Créditos comprados e cortesias foram preservados.',
                $r['alunos'],
                $r['professores'],
                $r['admins'],
                $r['escola'] > 0 ? 'sim' : 'não'
            ),
            'success'
        );
        header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
        exit;
    }

    private function nomeMasterLogado(): string
    {
        return mb_substr((string) ($_SESSION['master_user_nome'] ?? 'Master'), 0, 120);
    }

    /** Redireciona de volta à página TudiCoins da escola (com âncora) e encerra. */
    private function voltarCreditos(int $escolaId, string $ancora = ''): void
    {
        header('Location: ' . URL . '/master/escolas/' . $escolaId . '/creditos' . ($ancora !== '' ? '#' . $ancora : ''));
        exit;
    }

    public function creditosPlanoAplicar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            $this->voltarCreditos($id, 'plano');
        }
        $escola = $this->getEscolaOrFail($id);
        if (!MasterPlanoEscolaService::disponivel()) {
            $this->setFlashMessage('Planos indisponíveis. Rode a migration 2026_12_06_tudicoins_planos_cortesias_master.sql em /master/migrations.', 'error');
            $this->voltarCreditos($id, 'plano');
        }

        $por = $this->nomeMasterLogado();
        $observacao = mb_substr(trim((string) ($_POST['observacao'] ?? '')), 0, 255);
        $observacao = $observacao !== '' ? $observacao : null;
        $planoId = (int) ($_POST['plano_id'] ?? 0);

        if ($planoId <= 0) {
            MasterPlanoEscolaService::registrarRemocao($id, $por, $observacao);
            $this->setFlashMessage('Plano removido da escola. As cotas, flags e preços atuais continuam como estão.', 'success');
            $this->voltarCreditos($id, 'plano');
        }

        $plano = MasterPlanoEscolaService::buscar($planoId);
        if (!$plano || empty($plano['ativo'])) {
            $this->setFlashMessage('Plano não encontrado ou inativo.', 'error');
            $this->voltarCreditos($id, 'plano');
        }

        $habilitar = (string) ($_POST['habilitar'] ?? '') === '1';
        $aplicarTabela = (string) ($_POST['aplicar_tabela'] ?? '') === '1' && (int) ($plano['tabela_custo_id'] ?? 0) > 0;
        $renovarAgora = (string) ($_POST['renovar_agora'] ?? '') === '1';

        $config = [
            'creditos_mensal_aluno'     => (string) round((float) $plano['cota_aluno'], 4),
            'creditos_mensal_professor' => (string) round((float) $plano['cota_professor'], 4),
            'creditos_mensal_admin'     => (string) round((float) $plano['cota_admin'], 4),
            'creditos_mensal_escola'    => (string) round((float) $plano['cota_escola'], 4),
            'creditos_modo_pool_escola' => !empty($plano['modo_pool']) ? '1' : '0',
        ];
        if ($habilitar) {
            $config['creditos_habilitado'] = '1';
        }

        $avisos = [];
        try {
            if ($aplicarTabela) {
                $db = Database::getInstance();
                $pacIds = array_map(
                    static fn ($r) => (int) $r['catalogo_pacote_id'],
                    $db->fetchAll('SELECT catalogo_pacote_id FROM escolas_creditos_pacotes WHERE escola_id = ?', [$id])
                );
                // Planos B2C legados ficam como estão; só a tabela de preço muda.
                $plLegado = array_map(
                    static fn ($r) => (int) $r['catalogo_plano_id'],
                    $db->fetchAll('SELECT catalogo_plano_id FROM escolas_creditos_planos WHERE escola_id = ?', [$id])
                );
                \App\Services\MasterCreditosCatalogoSyncService::salvarVinculos($id, (int) $plano['tabela_custo_id'], $pacIds, $plLegado);
                $res = \App\Services\MasterCreditosCatalogoSyncService::sincronizarTenant($id);
                if (!empty($res['layout_patch']) && is_array($res['layout_patch'])) {
                    $config = array_merge($config, $res['layout_patch']);
                }
                foreach ($res['errors'] ?? [] as $erro) {
                    $avisos[] = (string) $erro;
                }
            }

            $this->setLayoutConfig($id, $config);
            $this->syncLayoutToTenant($id, array_keys($config));
            MasterPlanoEscolaService::registrarAplicacao($id, $plano, $por, $observacao);

            if (!empty($plano['modo_pool']) && MasterCortesiaTudiCoinsService::masterDisponivel()) {
                $bonusIndividual = (int) Database::getInstance()->fetch(
                    "SELECT COUNT(*) AS n FROM escolas_creditos_cortesias
                     WHERE escola_id = ? AND tipo = 'bonus' AND alvo <> 'escola' AND status = 'ativa' AND fim_em > NOW()",
                    [$id]
                )['n'];
                if ($bonusIndividual > 0) {
                    $avisos[] = 'Há bônus de cortesia por perfil ainda vigente; com a escola pagando o consumo, esse bônus não é gasto. Cancele-o e conceda para "Escola".';
                }
            }

            $renovou = false;
            if ($renovarAgora) {
                $pdo = $this->getTenantPdo($id);
                if ($pdo) {
                    $this->renovarCotaMensalEscola($pdo, $this->getMergedLayoutConfig($id, $escola));
                    $renovou = true;
                } else {
                    $avisos[] = 'Não foi possível conectar ao banco da escola para renovar o saldo.';
                }
            }
        } catch (\Throwable $e) {
            Logger::error('Falha ao aplicar plano TudiCoins: ' . $e->getMessage(), ['escola_id' => $id, 'plano_id' => $planoId]);
            $this->setFlashMessage('Erro ao aplicar o plano: ' . $e->getMessage(), 'error');
            $this->voltarCreditos($id, 'plano');
        }

        $msg = 'Plano "' . $plano['nome'] . '" aplicado.'
            . ($renovou ? ' Saldos renovados agora.' : ' Os saldos mudam na próxima renovação mensal (ou use Renovar todos).');
        if ($avisos !== []) {
            $msg .= ' Avisos: ' . implode(' ', $avisos);
        }
        $this->setFlashMessage($msg, $avisos === [] ? 'success' : 'warning');
        $this->voltarCreditos($id, 'plano');
    }

    public function creditosCortesiaCriar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            $this->voltarCreditos($id, 'cortesias');
        }
        $escola = $this->getEscolaOrFail($id);
        if (!MasterCortesiaTudiCoinsService::masterDisponivel()) {
            $this->setFlashMessage('Cortesias indisponíveis. Rode a migration 2026_12_06_tudicoins_planos_cortesias_master.sql em /master/migrations.', 'error');
            $this->voltarCreditos($id, 'cortesias');
        }
        $pdo = $this->getTenantPdo($id);
        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            $this->voltarCreditos($id, 'cortesias');
        }
        if (!MasterCortesiaTudiCoinsService::tenantDisponivel($pdo)) {
            $this->setFlashMessage('O banco desta escola ainda não tem as tabelas de cortesia. Rode a migration 2026_12_06_tudicoins_cortesias_tenant.sql para esta escola em /master/migrations.', 'error');
            $this->voltarCreditos($id, 'cortesias');
        }

        $layoutConfig = $this->getMergedLayoutConfig($id, $escola);
        $modoPool = ($layoutConfig['creditos_modo_pool_escola'] ?? '0') === '1';

        try {
            $this->ensureTenantWalletColumns($pdo);
            $cortesiaId = MasterCortesiaTudiCoinsService::criar($id, $pdo, $_POST, $this->nomeMasterLogado(), $modoPool);
            Logger::info('Master concedeu cortesia TudiCoins', ['escola_id' => $id, 'cortesia_id' => $cortesiaId]);
            $this->setFlashMessage('Cortesia #' . $cortesiaId . ' criada.', 'success');
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            Logger::error('Falha ao criar cortesia TudiCoins: ' . $e->getMessage(), ['escola_id' => $id]);
            $this->setFlashMessage('Erro ao criar a cortesia. Nada foi aplicado.', 'error');
        }
        $this->voltarCreditos($id, 'cortesias');
    }

    public function creditosCortesiaCancelar($id, $cortesiaId)
    {
        $this->requireMaster();
        $id = (int) $id;
        $cortesiaId = (int) $cortesiaId;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            $this->voltarCreditos($id, 'cortesias');
        }
        $this->getEscolaOrFail($id);
        $pdo = $this->getTenantPdo($id);
        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            $this->voltarCreditos($id, 'cortesias');
        }

        try {
            MasterCortesiaTudiCoinsService::cancelar($id, $cortesiaId, $pdo, $this->nomeMasterLogado());
            Logger::info('Master cancelou cortesia TudiCoins', ['escola_id' => $id, 'cortesia_id' => $cortesiaId]);
            $this->setFlashMessage('Cortesia cancelada. O bônus que sobrou deixou de valer e os módulos voltaram a cobrar.', 'success');
        } catch (\InvalidArgumentException $e) {
            $this->setFlashMessage($e->getMessage(), 'error');
        } catch (\Throwable $e) {
            Logger::error('Falha ao cancelar cortesia TudiCoins: ' . $e->getMessage(), ['escola_id' => $id, 'cortesia_id' => $cortesiaId]);
            $this->setFlashMessage('Erro ao cancelar a cortesia.', 'error');
        }
        $this->voltarCreditos($id, 'cortesias');
    }

    public function creditosPlanosSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
        exit;
    }

    public function creditosPacotesSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
        exit;
    }

    public function creditosPacotesEditar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
        exit;
    }

    public function creditosPacotesToggle($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
        exit;
    }

    public function creditosSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
            exit;
        }
        $this->getEscolaOrFail($id);
        $config = [];
        $config['creditos_habilitado'] = (!empty($_POST['creditos_habilitado']) && $_POST['creditos_habilitado'] === '1') ? '1' : '0';
        $config['creditos_liberar_escola_comprar'] = (!empty($_POST['creditos_liberar_escola_comprar']) && $_POST['creditos_liberar_escola_comprar'] === '1') ? '1' : '0';
        $config['creditos_exibir_menu_carteira'] = (!empty($_POST['creditos_exibir_menu_carteira']) && $_POST['creditos_exibir_menu_carteira'] === '1') ? '1' : '0';
        $config['creditos_modo_pool_escola'] = (!empty($_POST['creditos_modo_pool_escola']) && $_POST['creditos_modo_pool_escola'] === '1') ? '1' : '0';
        $config['creditos_aluno_pode_comprar'] = (!empty($_POST['creditos_aluno_pode_comprar']) && $_POST['creditos_aluno_pode_comprar'] === '1') ? '1' : '0';
        // EducaShop: se o aluno pode comprar, libera o menu automaticamente.
        if ($config['creditos_aluno_pode_comprar'] === '1') {
            $config['creditos_exibir_menu_comprar'] = '1';
        } else {
            $config['creditos_exibir_menu_comprar'] = (!empty($_POST['creditos_exibir_menu_comprar']) && $_POST['creditos_exibir_menu_comprar'] === '1') ? '1' : '0';
        }
        $config['creditos_mensal_aluno'] = (string) CreditosDecimalHelper::parsePost($_POST['creditos_mensal_aluno'] ?? 0);
        $config['creditos_mensal_professor'] = (string) CreditosDecimalHelper::parsePost($_POST['creditos_mensal_professor'] ?? 0);
        $config['creditos_mensal_admin'] = (string) CreditosDecimalHelper::parsePost($_POST['creditos_mensal_admin'] ?? 0);
        $config['creditos_mensal_escola'] = (string) CreditosDecimalHelper::parsePost($_POST['creditos_mensal_escola'] ?? 0);
        // Custos/cobra por ação vêm da tabela de preço vinculada (não editados aqui).
        // Com TudiCoins off, força off módulos 100% IA no layout da escola.
        if ($config['creditos_habilitado'] !== '1') {
            foreach (CreditosModuleRegistry::getFeatureModulesQueExigemTudiCoins() as $fm) {
                $config['module_' . $fm] = '0';
            }
        }
        $this->setLayoutConfig($id, $config);
        $this->syncLayoutToTenant($id, array_keys($config));
        $this->setFlashMessage('TudiCoins salvos com sucesso.', 'success');
        header('Location: ' . URL . '/master/escolas/' . $id . '/creditos');
        exit;
    }

    public function layout($id)
    {
        $this->requireMaster();
        $id = (int) $id;

        $this->renderDetail($id, 'layout', 'layout');
    }

    public function sliders($id)
    {
        $this->requireMaster();
        $id = (int) $id;

        $this->renderDetail($id, 'sliders', 'sliders');
    }

    public function slidersSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/sliders');
            exit;
        }
        $this->getEscolaOrFail($id);

        $raw = trim((string) ($_POST['dashboard_slider_items'] ?? '[]'));
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $this->setFlashMessage('JSON de slides inválido.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/sliders');
            exit;
        }

        $sanitized = [];
        $uploadFailures = [];
        $files = $_FILES['slider_images'] ?? null;
        foreach ($decoded as $rowIndex => $item) {
            if (!is_array($item)) {
                continue;
            }
            $img = trim((string) ($item['image_url'] ?? ''));
            $originalImage = trim((string) ($item['original_image_url'] ?? ''));
            $imageOptimized = !empty($item['image_optimized']) ? 1 : 0;
            $actionType = trim((string) ($item['action_type'] ?? 'external'));
            $moduleKey = trim((string) ($item['module_key'] ?? ''));
            if (!in_array($actionType, ['external', 'module'], true)) {
                $actionType = 'external';
            }
            $idx = isset($item['upload_index']) ? (int) $item['upload_index'] : (int) $rowIndex;
            if ($files && isset($files['error'][$idx]) && (int)$files['error'][$idx] === UPLOAD_ERR_OK) {
                try {
                    $uploaded = $this->uploadSliderImageForEscola($id, [
                        'name' => $files['name'][$idx] ?? '',
                        'type' => $files['type'][$idx] ?? '',
                        'tmp_name' => $files['tmp_name'][$idx] ?? '',
                        'error' => $files['error'][$idx] ?? UPLOAD_ERR_NO_FILE,
                        'size' => $files['size'][$idx] ?? 0,
                    ]);
                    $img = $uploaded['image_url'];
                    $originalImage = $uploaded['original_image_url'];
                    $imageOptimized = (int) $uploaded['image_optimized'];
                } catch (\Throwable $e) {
                    $uploadFailures[] = 'Slide ' . ($idx + 1) . ': ' . $e->getMessage();
                }
            }
            if ($img === '') {
                continue;
            }
            $sanitized[] = [
                'title' => trim((string) ($item['title'] ?? '')),
                'image_url' => $img,
                'original_image_url' => $originalImage !== '' ? $originalImage : $img,
                'image_optimized' => $imageOptimized,
                'link_url' => trim((string) ($item['link_url'] ?? '')),
                'action_type' => $actionType,
                'module_key' => $moduleKey,
                'active' => !empty($item['active']) ? 1 : 0,
            ];
        }

        if ($uploadFailures !== []) {
            $this->setFlashMessage('Nenhuma alteração foi salva. Corrija os uploads: ' . implode(' ', $uploadFailures), 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/sliders');
            exit;
        }

        $this->setLayoutConfig($id, [
            'dashboard_slider_items' => json_encode($sanitized, JSON_UNESCAPED_UNICODE),
        ]);
        $this->syncLayoutToTenant($id, ['dashboard_slider_items']);
        $this->setFlashMessage('Slides do dashboard salvos com sucesso.', 'success');
        header('Location: ' . URL . '/master/escolas/' . $id . '/sliders');
        exit;
    }

    private function uploadSliderImageForEscola(int $escolaId, array $file): array
    {
        $config = $this->config;
        $slug = $this->getEscolaSlug($escolaId);
        if ($slug === '') {
            throw new \RuntimeException('Cadastre o slug da escola antes de enviar imagens.');
        }
        $config['school'] = array_merge($config['school'] ?? [], ['code' => $slug]);
        $config['tenant'] = array_merge($config['tenant'] ?? [], ['slug' => $slug]);
        $config['media'] = array_merge($config['media'] ?? [], ['tenant_prefix' => true]);

        return (new ImagemSliderService($config))->salvar($file);
    }

    public function layoutSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/layout');
            exit;
        }
        $this->getEscolaOrFail($id);

        if (!class_exists('LayoutHelper', false)) {
        }

        $config = [];
        $uploadFailures = [];

        foreach ([
            'layout_logo_upload' => 'Logo principal',
            'layout_logo_navbar_upload' => 'Logo do navbar',
            'layout_logo_login_upload' => 'Logo da tela inicial',
            'layout_logo_1x1_upload' => 'Logo quadrado (1x1)',
            'layout_logo_white_upload' => 'Logo branca (modo dark/navbar)',
            'layout_logo_horizontal_white_upload' => 'Logo horizontal branca (modo dark/navbar)',
            'layout_login_cover_upload' => 'Capa da página de login'
        ] as $field => $label) {
            $url = $this->uploadLayoutImage($id, $field);
            if ($url !== null) {
                match ($field) {
                    'layout_logo_upload' => $config['logo_url'] = $url,
                    'layout_logo_navbar_upload' => $config['logo_navbar_url'] = $url,
                    'layout_logo_login_upload' => $config['logo_login_url'] = $url,
                    'layout_logo_1x1_upload' => $config['logo_1x1_url'] = $url,
                    'layout_logo_white_upload' => $config['logo_white_url'] = $url,
                    'layout_logo_horizontal_white_upload' => $config['logo_horizontal_white_url'] = $url,
                    'layout_login_cover_upload' => $config['login_cover_url'] = $url,
                    default => null,
                };
            } else {
                $file = $_FILES[$field] ?? null;
                if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                    $uploadFailures[] = $label;
                }
            }
        }

        $layoutKeys = [
            'layout_primary_color'      => 'primary_color',
            'layout_primary_text_color' => 'primary_text_color',
            'layout_button_primary_color' => 'button_primary_color',
            'layout_navbar_bg_color'    => 'navbar_bg_color',
            'layout_sidebar_text_color' => 'sidebar_text_color',
            'layout_secondary_color'    => 'secondary_color',
            'layout_secondary_text_color' => 'secondary_text_color',
            'layout_page_background_color' => 'page_background_color',
            'layout_logo_url'           => 'logo_url',
            'layout_logo_navbar_url'    => 'logo_navbar_url',
            'layout_logo_login_url'     => 'logo_login_url',
            'layout_logo_1x1_url'       => 'logo_1x1_url',
            'layout_logo_white_url'     => 'logo_white_url',
            'layout_logo_horizontal_white_url' => 'logo_horizontal_white_url',
            'layout_login_cover_url'    => 'login_cover_url',
            'layout_logo_use_login'     => 'logo_use_login',
            'layout_logo_use_navbar'    => 'logo_use_navbar',
            'layout_logo_size_login'    => 'logo_size_login',
            'layout_logo_size_navbar'   => 'logo_size_navbar',
            'layout_system_title'       => 'system_title',
            'layout_system_subtitle'    => 'system_subtitle',
            'layout_menu_colag_nome'    => 'menu_colag_nome',
            'layout_jornadas_ativas'    => 'jornadas_ativas_layout',
        ];

        $chavesCor = [
            'primary_color',
            'primary_text_color',
            'button_primary_color',
            'navbar_bg_color',
            'sidebar_text_color',
            'secondary_color',
            'secondary_text_color',
            'page_background_color',
        ];
        foreach ($layoutKeys as $postKey => $cfgKey) {
            $v = trim((string) ($_POST[$postKey] ?? ''));
            if ($v === '' || isset($config[$cfgKey])) {
                continue;
            }
            if (in_array($cfgKey, $chavesCor, true)) {
                $normalizado = LayoutHelper::sanitizarCorHex($v);
                if ($normalizado === null) {
                    continue;
                }
                $v = $normalizado;
            }
            $config[$cfgKey] = $v;
        }
        // Permitir limpar "qual logo usar" (Automático) salvando string vazia
        if (array_key_exists('layout_logo_use_login', $_POST)) {
            $config['logo_use_login'] = trim((string) ($_POST['layout_logo_use_login'] ?? ''));
        }
        if (array_key_exists('layout_logo_use_navbar', $_POST)) {
            $config['logo_use_navbar'] = trim((string) ($_POST['layout_logo_use_navbar'] ?? ''));
        }

        $mobileLayoutAluno = trim((string) ($_POST['layout_mobile_layout_aluno'] ?? ''));
        if ($mobileLayoutAluno !== '') {
            $decoded = json_decode($mobileLayoutAluno, true);
            if (!is_array($decoded)) {
                $this->setFlashMessage('O JSON do Bottom Nav (Mobile) está inválido. Corrija e salve novamente.', 'error');
                header('Location: ' . URL . '/master/escolas/' . $id . '/layout');
                exit;
            }
            $config['mobile_layout_aluno'] = $mobileLayoutAluno;
        } else {
            $this->removeLayoutConfigKey($id, 'mobile_layout_aluno');
        }

        $this->setLayoutConfig($id, $config);
        $this->syncLayoutToTenant($id, array_keys($config));

        if (!empty($uploadFailures)) {
            $this->setFlashMessage(
                'Layout salvo, mas a(s) imagem(ns) "' . implode('", "', $uploadFailures) . '" não puderam ser enviadas. Verifique formato (jpg, png, gif, webp), tamanho (máx. 10 MB) e permissões da pasta storage/files no servidor.',
                'warning'
            );
        } else {
            $this->setFlashMessage('Layout salvo com sucesso.', 'success');
        }
        header('Location: ' . URL . '/master/escolas/' . $id . '/layout');
        exit;
    }

    public function linksUteis($id)
    {
        $this->requireMaster();
        $id = (int) $id;

        $this->renderDetail($id, 'links-uteis', 'links-uteis');
    }

    public function linksUteisSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/links-uteis');
            exit;
        }
        $this->getEscolaOrFail($id);

        $config = [];
        $menuLinks = trim((string) ($_POST['layout_menu_links_submenu'] ?? ''));
        if ($menuLinks !== '') {
            $decoded = json_decode($menuLinks, true);
            $config['menu_links_submenu'] = is_array($decoded) ? json_encode($decoded) : $menuLinks;
        }

        $this->setLayoutConfig($id, $config);
        $this->syncLayoutToTenant($id, array_keys($config));

        $this->setFlashMessage('Links úteis salvos com sucesso.', 'success');
        header('Location: ' . URL . '/master/escolas/' . $id . '/links-uteis');
        exit;
    }

    public function appsExternos($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $logValidacao = [];
        $logValidacaoMaster = [];
        $pdo = $this->connectTenant($escola);
        if ($pdo) {
            try {
                $stmt = $pdo->query(
                    "SELECT id, app, evento, detalhes, created_at FROM log_validacao_apps_externos ORDER BY created_at DESC LIMIT 100"
                );
                if ($stmt) {
                    $logValidacao = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                }
            } catch (\Throwable $e) {
                // Tabela pode não existir ainda (migration 032 não executada)
            }
        }
        try {
            $masterDb = Database::getInstance();
            $stmt = $masterDb->query(
                "SELECT id, app, evento, detalhes, created_at FROM log_validacao_apps_externos ORDER BY created_at DESC LIMIT 100"
            );
            if ($stmt) {
                $logValidacaoMaster = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            }
        } catch (\Throwable $e) {
            // Tabela pode não existir no master (migration 033 não executada)
        }
        $this->renderDetail($id, 'apps-externos', 'apps-externos', [
            'log_validacao' => $logValidacao,
            'log_validacao_master' => $logValidacaoMaster,
        ]);
    }

    public function appsExternosSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/apps-externos');
            exit;
        }
        $this->getEscolaOrFail($id);

        $config = [];
        $appsKeys = [
            'educalabs_external_url',
            'games_external_url',
            'notes_external_url',
            'external_institution_id',
            'external_apps_validate_url',
        ];
        foreach ($appsKeys as $ak) {
            $v = trim((string) ($_POST[$ak] ?? ''));
            if ($v !== '') {
                $config[$ak] = $v;
            }
        }

        $externalAppsLinks = trim((string) ($_POST['layout_external_apps_links'] ?? ''));
        if ($externalAppsLinks !== '') {
            $decoded = json_decode($externalAppsLinks, true);
            $config['external_apps_links'] = is_array($decoded) ? json_encode($decoded) : $externalAppsLinks;
        }

        $this->setLayoutConfig($id, $config);
        $this->syncLayoutToTenant($id, array_keys($config));

        $this->setFlashMessage('Apps externos salvos com sucesso.', 'success');
        header('Location: ' . URL . '/master/escolas/' . $id . '/apps-externos');
        exit;
    }

    public function prompts($id)
    {
        $this->requireMaster();
        $id = (int) $id;

        $this->renderDetail($id, 'prompts', 'prompts');
    }

    public function promptsSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/prompts');
            exit;
        }
        $this->getEscolaOrFail($id);

        $promptKeys = [
            'prompt_tema', 'prompt_correcao', 'prompt_tudinha_chat', 'prompt_ocr',
            'prompt_ocr_formatacao', 'prompt_ocr_vision_system',
            'prompt_prova', 'prompt_prova_imagens', 'prompt_exercicios_jornada', 'prompt_exercicios_personalizados',
        ];

        $config = [];
        foreach ($promptKeys as $key) {
            $config[$key] = trim((string) ($_POST[$key] ?? ''));
        }

        // Compatibilidade com chaves usadas no tenant em versões antigas
        $legacyPromptMap = [
            'prompt_tema' => 'prompt_gerar_tema_redacao',
            'prompt_correcao' => 'prompt_corrigir_redacao',
            'prompt_ocr' => 'prompt_transcrever_imagem',
            'prompt_prova' => 'prompt_gerar_prova',
            'prompt_exercicios_jornada' => 'prompt_gerar_exercicios_jornada',
            'prompt_exercicios_personalizados' => 'prompt_gerar_exercicios_personalizados',
        ];
        foreach ($legacyPromptMap as $modernKey => $legacyKey) {
            $v = trim((string)($config[$modernKey] ?? ''));
            if ($v !== '') {
                $config[$legacyKey] = $v;
            }
        }

        $this->setLayoutConfig($id, $config);
        $this->syncLayoutToTenant($id, array_keys($config));

        $this->setFlashMessage('Prompts salvos com sucesso.', 'success');
        header('Location: ' . URL . '/master/escolas/' . $id . '/prompts');
        exit;
    }

    public function limites($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);

        $db = Database::getInstance();
        $limites = $db->query(
            "SELECT * FROM limites_escolas WHERE escola_id = ?",
            [$id]
        )->fetch(\PDO::FETCH_ASSOC);

        $counts = [
            'alunos'      => 0,
            'professores' => 0,
            'admins'      => 0,
        ];

        $pdo = $this->connectTenant($escola);
        if ($pdo) {
            try {
                $counts['alunos'] = (int) $pdo->query("SELECT COUNT(*) FROM alunos WHERE ativo = 1")->fetchColumn();
            } catch (\PDOException $e) {}
            try {
                $counts['professores'] = (int) $pdo->query("SELECT COUNT(*) FROM professores WHERE ativo = 1")->fetchColumn();
            } catch (\PDOException $e) {}
            try {
                $counts['admins'] = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE tipo = 'admin_escola'")->fetchColumn();
            } catch (\PDOException $e) {}
        }

        $this->renderDetail($id, 'limites', 'limites', [
            'limites' => $limites ?: [],
            'counts'  => $counts,
        ]);
    }

    public function limitesSalvar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Recarregue a página e tente novamente.', 'error');
            header('Location: ' . URL . '/master/escolas/' . $id . '/limites');
            exit;
        }
        $this->getEscolaOrFail($id);

        $fields = [
            'max_alunos', 'max_professores', 'max_admins',
            'max_storage_mb', 'max_tokens_ia_mes', 'max_custo_ia_mes_usd',
        ];

        $values = [];
        foreach ($fields as $f) {
            $values[$f] = $_POST[$f] ?? null;
        }

        $db = Database::getInstance();
        $setClauses = [];
        $params = [$id];
        $insertCols = ['escola_id'];
        $insertPlaceholders = ['?'];

        foreach ($fields as $f) {
            $insertCols[] = $f;
            $insertPlaceholders[] = '?';
            $setClauses[] = "{$f} = VALUES({$f})";
            $params[] = $values[$f] !== null && $values[$f] !== '' ? $values[$f] : null;
        }

        $sql = "INSERT INTO limites_escolas (" . implode(', ', $insertCols) . ")
                VALUES (" . implode(', ', $insertPlaceholders) . ")
                ON DUPLICATE KEY UPDATE " . implode(', ', $setClauses);

        $db->query($sql, $params);

        $this->setFlashMessage('Limites salvos com sucesso.', 'success');
        header('Location: ' . URL . '/master/escolas/' . $id . '/limites');
        exit;
    }


    public function banco($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);

        $db = Database::getInstance();

        $migrationsExecutadas = $db->query(
            "SELECT migration_name FROM migrations_escolas WHERE escola_id = ?",
            [$id]
        )->fetchAll(\PDO::FETCH_COLUMN);

        $migrationDir = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4)) . '/database/migrations';
        $migrationFiles = [];
        if (is_dir($migrationDir)) {
            $files = scandir($migrationDir);
            foreach ($files as $f) {
                if (pathinfo($f, PATHINFO_EXTENSION) !== 'sql') continue;
                if (stripos($f, '_rollback') !== false) continue;
                if (stripos($f, 'master') !== false) continue;
                $migrationFiles[] = $f;
            }
            sort($migrationFiles);
        }

        $connectionOk = null;
        $connectionError = null;
        if (!empty($escola['db_host']) && !empty($escola['db_nome_banco'])) {
            $pdo = $this->connectTenant($escola);
            if ($pdo) {
                $connectionOk = true;
            } else {
                $connectionOk = false;
                $connectionError = 'Não foi possível conectar ao banco de dados da escola.';
            }
        }

        $schemaPendentes = null;
        try {
            $executadasSet = array_fill_keys($migrationsExecutadas, true);
            $schemaPendentes = 0;
            foreach (MysqlProvisioningService::listarArquivosMigrationTenant() as $arquivo) {
                if (!$this->migrationContaParaSchema((string) $arquivo['file'])) {
                    continue;
                }
                if (!isset($executadasSet[$arquivo['file']])) {
                    $schemaPendentes++;
                }
            }
        } catch (\Throwable $e) {
            $schemaPendentes = null;
        }

        $this->renderDetail($id, 'banco', 'banco', [
            'migration_files'      => $migrationFiles,
            'migrations_executadas'=> $migrationsExecutadas,
            'connection_ok'        => $connectionOk,
            'connection_error'     => $connectionError,
            'schema_pendentes'     => $schemaPendentes,
        ]);
    }

    /**
     * Baixa a estrutura do banco da escola (sem dados) e grava database/educa_core.sql.
     * Só segue com a senha do master logado e com as migrations de schema em dia.
     */
    public function baixarSchema($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $volta = '/master/escolas/' . $id . '/banco';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Abra a tela de novo e confirme outra vez.', 'error');
            $this->redirect($volta);
            return;
        }

        $senha = (string) ($_POST['confirm_senha'] ?? '');
        if ($senha === '') {
            $this->setFlashMessage('Informe sua senha de acesso para pegar o schema.', 'error');
            $this->redirect($volta);
            return;
        }
        $bloqueioAte = (int) ($_SESSION['master_schema_senha_ate'] ?? 0);
        if ($bloqueioAte > time()) {
            $this->setFlashMessage('Senha incorreta várias vezes. Espere alguns minutos e tente de novo.', 'error');
            $this->redirect($volta);
            return;
        }

        $masterUser = Database::getInstance()->query(
            'SELECT senha_hash FROM usuarios_master WHERE id = :id AND ativo = 1',
            ['id' => (int) ($_SESSION[self::SESSION_MASTER_USER_ID] ?? 0)]
        )->fetch(\PDO::FETCH_ASSOC);
        if (!$masterUser || !password_verify($senha, (string) ($masterUser['senha_hash'] ?? ''))) {
            $falhas = (int) ($_SESSION['master_schema_senha_falhas'] ?? 0) + 1;
            $_SESSION['master_schema_senha_falhas'] = $falhas;
            if ($falhas >= 5) {
                $_SESSION['master_schema_senha_ate'] = time() + 600;
                $_SESSION['master_schema_senha_falhas'] = 0;
            }
            $this->setFlashMessage('Senha incorreta. O schema não foi gerado.', 'error');
            $this->redirect($volta);
            return;
        }
        unset($_SESSION['master_schema_senha_falhas'], $_SESSION['master_schema_senha_ate']);

        $escola = $this->getEscolaOrFail($id);
        $pendentes = $this->contarMigrationsSchemaPendentes($id);
        if ($pendentes === null) {
            $this->setFlashMessage('Não foi possível conferir as migrations desta escola. O schema não foi gerado.', 'error');
            $this->redirect($volta);
            return;
        }
        if ($pendentes > 0) {
            $this->setFlashMessage('Esta escola ainda tem migrations pendentes. Rode as pendentes antes de pegar o schema.', 'error');
            $this->redirect($volta);
            return;
        }

        $pdo = $this->connectTenant($escola);
        if (!$pdo instanceof \PDO) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola. O schema não foi gerado.', 'error');
            $this->redirect($volta);
            return;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        try {
            $origem = trim((string) ($escola['nome'] ?? '')) . ' / ' . trim((string) ($escola['db_nome_banco'] ?? ''));
            $sql = SchemaTenantService::gerar($pdo, $origem);
        } catch (\Throwable $e) {
            error_log('[baixarSchema] escola=' . $id . ' ' . $e->getMessage());
            $this->setFlashMessage('Não foi possível ler o schema desta escola.', 'error');
            $this->redirect($volta);
            return;
        }

        $destino = MysqlProvisioningService::caminhoSchemaBaseTenant();
        $temporario = $destino . '.tmp.' . bin2hex(random_bytes(4));
        $gravado = @file_put_contents($temporario, $sql, LOCK_EX);
        if ($gravado !== strlen($sql) || !@rename($temporario, $destino)) {
            if (is_file($temporario)) {
                @unlink($temporario);
            }
            $this->setFlashMessage('O schema foi lido, mas não foi possível gravar database/educa_core.sql no servidor.', 'error');
            $this->redirect($volta);
            return;
        }
        error_log(
            '[baixarSchema] master=' . (int) ($_SESSION[self::SESSION_MASTER_USER_ID] ?? 0)
            . ' escola=' . $id
            . ' bytes=' . strlen($sql)
        );

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="educa_core.sql"');
        header('Content-Length: ' . (string) strlen($sql));
        header('Cache-Control: no-store');
        echo $sql;
        exit;
    }

    /**
     * Migrations de schema ainda não registradas nesta escola.
     * Cargas pontuais (importar_dados_*) e a Expo Colag ficam de fora:
     * tabela que esta escola não tem simplesmente não entra no arquivo.
     */
    private function migrationContaParaSchema(string $arquivo): bool
    {
        return stripos($arquivo, 'expo_colag') === false;
    }

    private function contarMigrationsSchemaPendentes(int $escolaId): ?int
    {
        try {
            $rows = Database::getInstance()->query(
                'SELECT migration_name FROM migrations_escolas WHERE escola_id = :escola_id',
                ['escola_id' => $escolaId]
            )->fetchAll(\PDO::FETCH_COLUMN);
            $executadas = array_fill_keys($rows, true);
            $pendentes = 0;
            foreach (MysqlProvisioningService::listarArquivosMigrationTenant() as $arquivo) {
                if (!$this->migrationContaParaSchema((string) $arquivo['file'])) {
                    continue;
                }
                if (!isset($executadas[$arquivo['file']])) {
                    $pendentes++;
                }
            }
            return $pendentes;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Confirmação da limpeza. A tela só abre para o banco fixo no serviço.
     */
    public function limparDados($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $nomeBanco = (string) ($escola['db_nome_banco'] ?? '');
        if (!LimparDadosEscolaEducaService::bancoPermitido($nomeBanco)) {
            $this->setFlashMessage('Esta limpeza só existe para o banco ' . LimparDadosEscolaEducaService::BANCO_PERMITIDO . '.', 'error');
            $this->redirect('/master/escolas/' . $id . '/banco');
            return;
        }

        $inspecao = ['ok' => false, 'erro' => 'Não foi possível conectar ao banco da escola.'];
        $pdo = $this->connectTenant($escola);
        if ($pdo instanceof \PDO) {
            $inspecao = LimparDadosEscolaEducaService::inspecionar($pdo);
        }

        $this->viewWithLayout('master', 'master/escolas/limpar-dados', [
            'title' => 'Limpar dados — ' . ($escola['nome'] ?? ''),
            'page_title' => 'Limpar dados',
            'current_page' => 'escolas',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Admin',
            'escola' => $escola,
            'escola_id' => $id,
            'inspecao' => $inspecao,
            'flash' => $this->getFlashMessage(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    /**
     * Esvazia o banco somente se a confirmação e a conexão ativa forem o banco permitido.
     */
    public function limparDadosExecutar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Abra a tela de novo e confirme outra vez.', 'error');
            $this->redirect('/master/escolas/' . $id . '/limpar-dados');
            return;
        }

        $escola = $this->getEscolaOrFail($id);
        $nomeBanco = (string) ($escola['db_nome_banco'] ?? '');
        $volta = '/master/escolas/' . $id . '/limpar-dados';
        if (!LimparDadosEscolaEducaService::bancoPermitido($nomeBanco)) {
            $this->setFlashMessage('Recusado: esta escola não usa o banco permitido. Nada foi alterado.', 'error');
            $this->redirect('/master/escolas/' . $id . '/banco');
            return;
        }

        $confirmacao = trim((string) ($_POST['confirmacao_banco'] ?? ''));
        $frase = trim((string) ($_POST['frase'] ?? ''));
        $marcou = (string) ($_POST['confirmar_exclusao'] ?? '') === '1';
        if ($confirmacao !== LimparDadosEscolaEducaService::BANCO_PERMITIDO
            || $frase !== LimparDadosEscolaEducaService::FRASE_CONFIRMACAO
            || !$marcou) {
            $this->setFlashMessage('Confirmação incompleta. Nada foi alterado.', 'error');
            $this->redirect($volta);
            return;
        }

        $pdo = $this->connectTenant($escola);
        if (!$pdo instanceof \PDO) {
            $this->setFlashMessage('Não foi possível conectar ao banco. Nada foi alterado.', 'error');
            $this->redirect($volta);
            return;
        }

        @set_time_limit(0);
        $resultado = LimparDadosEscolaEducaService::executar($pdo, $nomeBanco);
        if (empty($resultado['ok'])) {
            $detalhe = (string) ($resultado['erro'] ?? 'A limpeza foi recusada.');
            $falhas = $resultado['falhas'] ?? [];
            if (is_array($falhas) && $falhas !== []) {
                $detalhe .= ' Falhas: ' . implode(' | ', array_slice($falhas, 0, 5));
            }
            $this->setFlashMessage($detalhe, 'error');
            $this->redirect($volta);
            return;
        }

        $this->setFlashMessage(
            'Dados esvaziados em ' . LimparDadosEscolaEducaService::BANCO_PERMITIDO
            . '. Tabelas limpas: ' . (int) ($resultado['tabelas_limpas'] ?? 0)
            . '. Registros em usuarios preservados: ' . (int) ($resultado['usuarios'] ?? 0) . '.',
            'success'
        );
        $this->redirect($volta);
    }

    /**
     * Confirma zerar o banco permitido e em seguida popular a carga EM 2025.
     */
    public function zerarEPopular($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        $nomeBanco = (string) ($escola['db_nome_banco'] ?? '');
        if (!LimparDadosEscolaEducaService::bancoPermitido($nomeBanco)) {
            $this->setFlashMessage('Esta ação só existe para o banco ' . LimparDadosEscolaEducaService::BANCO_PERMITIDO . '.', 'error');
            $this->redirect('/master/escolas');
            return;
        }

        $arquivo = LimparDadosEscolaEducaService::ARQUIVO_CARGA;
        $caminho = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4)) . '/database/migrations/' . $arquivo;
        $inspecao = ['ok' => false, 'erro' => 'Não foi possível conectar ao banco da escola.'];
        if (!is_file($caminho)) {
            $inspecao = ['ok' => false, 'erro' => 'Arquivo da carga não encontrado: ' . $arquivo];
        } else {
            $pdo = $this->connectTenant($escola);
            if ($pdo instanceof \PDO) {
                $catalogo = LimparDadosEscolaEducaService::catalogoProntoParaCarga($pdo);
                if ($catalogo !== null) {
                    $inspecao = ['ok' => false, 'erro' => $catalogo];
                } else {
                    $inspecao = LimparDadosEscolaEducaService::inspecionar(
                        $pdo,
                        LimparDadosEscolaEducaService::PRESERVAR_NA_CARGA
                    );
                }
            }
        }

        $this->viewWithLayout('master', 'master/escolas/zerar-popular', [
            'title' => 'Zerar e popular — ' . ($escola['nome'] ?? ''),
            'page_title' => 'Zerar e popular',
            'current_page' => 'escolas',
            'master_nome' => $_SESSION['master_user_nome'] ?? 'Admin',
            'escola' => $escola,
            'escola_id' => $id,
            'arquivo_carga' => $arquivo,
            'inspecao' => $inspecao,
            'flash' => $this->getFlashMessage(),
            'csrf_token' => $this->generateCsrfToken(),
        ]);
    }

    /**
     * Enfileira limpeza + carga. O nome do banco e o arquivo não vêm do formulário.
     */
    public function zerarEPopularExecutar($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $volta = '/master/escolas/' . $id . '/zerar-e-popular';
        if (!$this->verifyCsrfToken($_POST['_token'] ?? '')) {
            $this->setFlashMessage('Sessão expirada. Abra a tela de novo e confirme outra vez.', 'error');
            $this->redirect($volta);
            return;
        }

        $escola = $this->getEscolaOrFail($id);
        $nomeBanco = (string) ($escola['db_nome_banco'] ?? '');
        if (!LimparDadosEscolaEducaService::bancoPermitido($nomeBanco)) {
            $this->setFlashMessage('Recusado: esta escola não usa o banco permitido. Nada foi alterado.', 'error');
            $this->redirect('/master/escolas');
            return;
        }

        $confirmacao = trim((string) ($_POST['confirmacao_banco'] ?? ''));
        $frase = trim((string) ($_POST['frase'] ?? ''));
        $marcou = (string) ($_POST['confirmar_exclusao'] ?? '') === '1';
        if ($confirmacao !== LimparDadosEscolaEducaService::BANCO_PERMITIDO
            || $frase !== LimparDadosEscolaEducaService::FRASE_CONFIRMACAO
            || !$marcou) {
            $this->setFlashMessage('Confirmação incompleta. Nada foi alterado.', 'error');
            $this->redirect($volta);
            return;
        }

        $arquivo = LimparDadosEscolaEducaService::ARQUIVO_CARGA;
        $caminho = (defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 4)) . '/database/migrations/' . $arquivo;
        if (!is_file($caminho)) {
            $this->setFlashMessage('Arquivo da carga não encontrado. Nada foi alterado.', 'error');
            $this->redirect($volta);
            return;
        }

        $pdo = $this->connectTenant($escola);
        if (!$pdo instanceof \PDO) {
            $this->setFlashMessage('Não foi possível conectar ao banco. Nada foi alterado.', 'error');
            $this->redirect($volta);
            return;
        }
        $catalogo = LimparDadosEscolaEducaService::catalogoProntoParaCarga($pdo);
        if ($catalogo !== null) {
            $this->setFlashMessage($catalogo, 'error');
            $this->redirect($volta);
            return;
        }

        $masterPdo = Database::getInstance()->getPdo();
        if (!$masterPdo instanceof \PDO || !MasterFilaService::tabelaExiste($masterPdo)) {
            $this->setFlashMessage('A fila do Master não está configurada. Nada foi alterado.', 'error');
            $this->redirect($volta);
            return;
        }
        if (MasterFilaService::temJobAbertoDaEscola(MasterFilaService::TIPO_MIGRATION_ESCOLA, $id)) {
            $this->setFlashMessage('Já existe uma carga desta escola em andamento. Nada novo foi iniciado.', 'error');
            $this->redirect($volta);
            return;
        }

        try {
            $jobId = MasterFilaService::enfileirar(
                MasterFilaService::TIPO_MIGRATION_ESCOLA,
                [
                    'escola_id' => $id,
                    'migrations' => [$arquivo],
                    'zerar_antes' => true,
                ],
                null,
                $id,
                (int) ($_SESSION[self::SESSION_MASTER_USER_ID] ?? 0)
            );
        } catch (\Throwable $e) {
            $this->setFlashMessage('Não foi possível enfileirar: ' . $e->getMessage(), 'error');
            $this->redirect($volta);
            return;
        }

        $this->setFlashMessage(
            'Limpeza e carga EM 2025 enfileiradas no banco ' . LimparDadosEscolaEducaService::BANCO_PERMITIDO
            . ' (job ' . $jobId . '). Pode fechar esta janela; a carga segue em segundo plano.',
            'success'
        );
        $this->redirect('/master/escolas');
    }

    /**
     * Painel somente leitura: andamento das provas no banco da escola.
     * Não altera realização, bloco nem acesso do aluno.
     */
    public function provasAoVivo($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);
        header('Cache-Control: no-store');


        $pdo = $this->connectTenant($escola);
        if (!$pdo) {
            $this->renderDetail($id, 'provas-ao-vivo', 'provas-ao-vivo', [
                'tenant_ok' => false,
                'atualizado_em' => date('H:i:s'),
            ]);
            return;
        }

        $servico = new MasterProvasAoVivoService();
        $painel = $servico->montarPainel($pdo, (int) ($_GET['bloco_id'] ?? 0));

        $this->renderDetail($id, 'provas-ao-vivo', 'provas-ao-vivo', array_merge($painel, [
            'tenant_ok' => true,
            'atualizado_em' => date('H:i:s'),
        ]));
    }

    /**
     * PDF de efetividade da prova na plataforma (participação, horários e saídas).
     */
    public function provasAoVivoPdf($id)
    {
        $this->requireMaster();
        $id = (int) $id;
        $escola = $this->getEscolaOrFail($id);


        $pdo = $this->connectTenant($escola);
        if (!$pdo) {
            $this->setFlashMessage('Não foi possível conectar ao banco da escola.', 'error');
            $this->redirect('/master/escolas/' . $id . '/provas-ao-vivo');
            return;
        }

        $servico = new MasterProvasAoVivoService();
        $relatorio = $servico->montarRelatorioEfetividade($pdo, (int) ($_GET['bloco_id'] ?? 0));
        if (empty($relatorio['bloco'])) {
            $this->setFlashMessage('Nenhum bloco de prova encontrado para gerar o relatório.', 'error');
            $this->redirect('/master/escolas/' . $id . '/provas-ao-vivo');
            return;
        }

        $viewFile = $this->resolveViewPath('master/escolas/detail/provas-ao-vivo-pdf');
        if ($viewFile === null) {
            $this->setFlashMessage('Modelo do relatório PDF não encontrado.', 'error');
            $this->redirect('/master/escolas/' . $id . '/provas-ao-vivo');
            return;
        }

        ob_start();
        extract([
            'escola' => $escola,
            'bloco' => $relatorio['bloco'],
            'materias' => $relatorio['materias'] ?? [],
            'alunos' => $relatorio['alunos'] ?? [],
            'efetividade' => $relatorio['efetividade'] ?? [],
            'eventos' => $relatorio['eventos'] ?? [],
            'rotulos_evento' => MasterProvasAoVivoService::rotulosTipoEvento(),
            'logo_data' => $this->logoEducatudoDataUri(),
            'gerado_em' => date('d/m/Y H:i'),
        ], EXTR_SKIP);
        require $viewFile;
        $html = (string) ob_get_clean();

        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) ($relatorio['bloco']['titulo'] ?? 'prova'));
        $slug = trim((string) $slug, '_-') ?: 'prova';
        $filename = 'efetividade_prova_' . $slug . '_' . date('Ymd_His') . '.pdf';
        $this->outputPdfPaisagem($html, $filename);
    }

    private function logoEducatudoDataUri(): string
    {
        $path = dirname(__DIR__, 3) . '/public/assets/logos/logo-educatudo-black.png';
        if (!is_file($path) || !is_readable($path)) {
            return '';
        }
        $bin = @file_get_contents($path);
        if (!is_string($bin) || $bin === '') {
            return '';
        }
        return 'data:image/png;base64,' . base64_encode($bin);
    }

    private function outputPdfPaisagem(string $html, string $filename): void
    {
        $oldDisplayErrors = ini_get('display_errors');
        ini_set('display_errors', '0');
        try {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $options = new \Dompdf\Options();
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');
            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            header('Content-Type: application/pdf');
            header('Content-Disposition: inline; filename="' . $filename . '"');
            header('Cache-Control: private, max-age=0, must-revalidate');
            echo $dompdf->output();
            exit;
        } finally {
            ini_set('display_errors', (string) $oldDisplayErrors);
        }
    }
}

}

if (!class_exists('MasterEscolaDetailController', false) && class_exists(__NAMESPACE__ . '\\MasterEscolaDetailController', false)) {
    class_alias(__NAMESPACE__ . '\\MasterEscolaDetailController', 'MasterEscolaDetailController');
}
