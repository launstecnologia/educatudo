<?php

namespace App\Dominio\Escola\Services;

use App\Core\FeatureGate;
use App\Core\LayoutHelper;

/**
 * Montagem livre do menu lateral do professor (árvore em config_layout).
 */
class MontagemMenuProfessorService
{
    public const CHAVE_CONFIG = 'menu_montagem_professor';

    /** @var array{versao:int,itens:list<array<string,mixed>>}|null */
    private static ?array $memoMontagem = null;

    /** @var string */
    private static string $memoTenant = '';

    public static function limparMemo(): void
    {
        self::$memoMontagem = null;
        self::$memoTenant = '';
    }

    /**
     * Catálogo de links nativos (sem grupos dinâmicos / links custom / apps).
     *
     * @return array<string, array{nome:string,href:string,modulo:?string,icone:string,active?:string|list<string>,raiz?:bool}>
     */
    public static function catalogoNativo(): array
    {
        return [
            'dashboard' => [
                'nome' => 'Dashboard',
                'href' => '/professor/dashboard',
                'modulo' => null,
                'icone' => 'M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2H5a2 2 0 00-2-2z',
                'active' => 'dashboard',
                'raiz' => true,
            ],
            'biblioteca' => [
                'nome' => 'Biblioteca',
                'href' => '/professor/biblioteca',
                'modulo' => 'biblioteca',
                'icone' => 'M12 6.5C9 4 5 4 2 5v14c3-1 7-1 10 1 3-2 7-2 10-1V5c-3-1-7-1-10 1.5ZM12 7v13',
                'active' => 'biblioteca',
                'raiz' => true,
                'partial' => 'biblioteca_portal',
            ],
            'grade_horaria' => [
                'nome' => 'Minha grade',
                'href' => '/professor/grade-horaria',
                'modulo' => null,
                'icone' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                'active' => 'grade_horaria',
                'raiz' => true,
            ],
            'minha_carteira' => [
                'nome' => 'Minha Carteira',
                'href' => '/professor/carteira',
                'modulo' => 'creditos_carteira_prof',
                'icone' => 'M3 7.5A2.5 2.5 0 015.5 5H18a2 2 0 012 2v2H6a2 2 0 00-2 2v6.5A2.5 2.5 0 016.5 20H18a2 2 0 002-2v-2H6a2 2 0 01-2-2V7.5z',
                'active' => 'carteira',
                'raiz' => true,
            ],
            'recarregar_tudicoins' => [
                'nome' => 'Recarregar TudiCoins',
                'href' => '/professor/carteira/comprar',
                'modulo' => 'creditos_comprar_prof',
                'icone' => 'M3 4h2l.4 2M7 13h10l4-8H6.4M7 13L5.4 6M7 13l-1.2 4.2A1 1 0 006.76 18h10.48a1 1 0 00.96-.73L19 13M10 21a1 1 0 100-2 1 1 0 000 2zm8 0a1 1 0 100-2 1 1 0 000 2z',
                'active' => 'educashop',
                'raiz' => true,
            ],
            'ead' => [
                'nome' => 'EducaEAD',
                'href' => '/professor/ava',
                'modulo' => 'ead',
                'icone' => 'M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z',
                'active' => 'ava',
                'raiz' => true,
            ],
            'expo_colag' => [
                'nome' => 'Expo Colag',
                'href' => '/professor/expo-colag',
                'modulo' => 'expo_colag',
                'icone' => 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
                'active' => 'expo-colag',
            ],
            'planos_aula' => [
                'nome' => 'Planos de Aula',
                'href' => '/professor/planos-aula',
                'modulo' => 'module_professor_planos_aula',
                'icone' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                'active' => 'planos-aula',
            ],
            'diarios' => [
                'nome' => 'Diários de Classe',
                'href' => '/professor/diarios',
                'modulo' => 'diario_classe',
                'icone' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
                'active' => 'diarios_classe',
            ],
            'conselho' => [
                'nome' => 'Conselho de Classe',
                'href' => '/professor/conselhos',
                'modulo' => 'conselho_classe',
                'icone' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z',
                'active' => 'conselho_classe',
            ],
            'jornadas' => [
                'nome' => 'Jornada do Aluno',
                'href' => '/professor/jornadas',
                'modulo' => 'jornadas_prof',
                'icone' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13C19.832 18.477 18.246 18 16.5 18c-1.746 0-3.332.477-4.5 1.253',
                'active' => 'jornadas',
            ],
            'provas' => [
                'nome' => 'Provas Online',
                'href' => '/professor/provas',
                'modulo' => 'professor_provas_gate',
                'icone' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
                'active' => 'provas',
            ],
            'provas_bimestral' => [
                'nome' => 'Provas Bimestral',
                'href' => '/professor/provas-bimestral',
                'modulo' => 'professor_provas_gate',
                'icone' => 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
                'active' => 'provas_bimestral',
            ],
            'questoes' => [
                'nome' => 'Questões',
                'href' => '/professor/questoes',
                'modulo' => null,
                'icone' => 'M8 9h8M8 13h6m-6 4h8M5 5h14a2 2 0 012 2v10a2 2 0 01-2 2H7l-4 3V7a2 2 0 012-2z',
                'active' => 'questoes',
            ],
            'arquivos' => [
                'nome' => 'Arquivos',
                'href' => '/professor/arquivos',
                'modulo' => 'module_professor_arquivos',
                'icone' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
                'active' => 'arquivos',
            ],
            'educaflow' => [
                'nome' => 'EducaFlow',
                'href' => '/professor/chat',
                'modulo' => 'chat_professor',
                'icone' => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
                'active' => 'chat',
            ],
            'meu_material' => [
                'nome' => 'MeuMaterial',
                'href' => '/professor/apostilas-ia',
                'modulo' => 'module_professor_apostilas',
                'icone' => 'M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z',
                'active' => 'apostilas-ia',
            ],
            'minha_apostila' => [
                'nome' => 'Minha Apostila',
                'href' => '/professor/apostilas',
                'modulo' => 'module_professor_apostilas',
                'icone' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13',
                'active' => 'apostilas',
            ],
            'redacao_listagem' => [
                'nome' => 'Propostas de Redação',
                'href' => '/professor/redacao-configuravel',
                'modulo' => 'redacao_prof',
                'icone' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z',
                'active' => 'essays',
            ],
            'redacao_relatorio' => [
                'nome' => 'Relatório de Redação',
                'href' => '/professor/redacao-configuravel/relatorio',
                'modulo' => 'redacao_prof',
                'icone' => 'M9 17v-6m3 6V7m3 10v-4m4 6H5a2 2 0 01-2-2V5a2 2 0 012-2h14a2 2 0 012 2v12a2 2 0 01-2 2z',
                'active' => 'essays-report',
            ],
            'comunicacao_pais' => [
                'nome' => 'Recados aos pais',
                'href' => '/professor/comunicacao-pais',
                'modulo' => null,
                'icone' => 'M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
                'active' => 'comunicacao-pais',
                'gate_extra' => 'comunicacao_pais',
            ],
            'educaclub' => [
                'nome' => 'EducaClub',
                'href' => '/professor/educaclub',
                'modulo' => 'educaclub',
                'icone' => 'M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z',
                'active' => 'educaclub',
            ],
            'mural_recados' => [
                'nome' => 'Mural de Recados',
                'href' => '/professor/mural-recados',
                'modulo' => 'mural_recados',
                'icone' => 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10',
                'active' => 'mural-recados',
            ],
            'gerar_slides' => [
                'nome' => 'Educa Slides',
                'href' => '/professor/gerar-slides',
                'modulo' => 'professor_gerar_slides',
                'icone' => 'M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1z',
                'active' => 'gerar-slides',
                'raiz' => true,
            ],
            'tutoriais' => [
                'nome' => 'Tutoriais',
                'href' => '/professor/tutoriais',
                'modulo' => null,
                'icone' => 'M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z',
                'active' => 'tutoriais',
                'raiz' => true,
            ],
        ];
    }

    /**
     * @return array{versao:int,itens:list<array<string,mixed>>}
     */
    /**
     * A navbar montada só substitui o menu de hoje quando a escola salvou uma montagem.
     */
    public static function montagemSalva(): bool
    {
        $bruto = LayoutHelper::get(self::CHAVE_CONFIG, '');
        if (!is_string($bruto) || trim($bruto) === '') {
            return false;
        }
        $json = json_decode($bruto, true);

        return is_array($json) && isset($json['itens']) && is_array($json['itens']) && $json['itens'] !== [];
    }

    public static function lerMontagem(): array
    {
        $tenant = defined('TENANT_ID') ? (string) TENANT_ID : '';
        if (self::$memoMontagem !== null && self::$memoTenant === $tenant) {
            return self::$memoMontagem;
        }

        $bruto = LayoutHelper::get(self::CHAVE_CONFIG, '');
        if (is_string($bruto) && trim($bruto) !== '') {
            $json = json_decode($bruto, true);
            if (is_array($json) && isset($json['itens']) && is_array($json['itens'])) {
                $norm = self::normalizar($json);
                self::$memoMontagem = $norm;
                self::$memoTenant = $tenant;

                return $norm;
            }
        }

        $padrao = self::layoutPadrao();
        self::$memoMontagem = $padrao;
        self::$memoTenant = $tenant;

        return $padrao;
    }

    /**
     * Normaliza árvore; null se inválida/vazia (para rejeitar no save).
     *
     * @param array<string, mixed> $layout
     * @return array{versao:int,itens:list<array<string,mixed>>}|null
     */
    public static function normalizarOuNulo(array $layout): ?array
    {
        $catalogo = self::catalogoCompleto();
        $chavesOk = array_fill_keys(array_keys($catalogo), true);
        $usados = [];
        $itensOut = [];

        $linhas = $layout['itens'] ?? [];
        if (!is_array($linhas)) {
            return null;
        }

        foreach ($linhas as $item) {
            if (!is_array($item)) {
                continue;
            }
            $tipo = (string) ($item['tipo'] ?? '');
            if ($tipo === 'grupo') {
                $chave = self::sanitizarChaveGrupo((string) ($item['chave'] ?? ''));
                if ($chave === '' || isset($usados[$chave])) {
                    $chave = 'grupo_' . substr(md5(uniqid((string) mt_rand(), true)), 0, 8);
                }
                $usados[$chave] = true;
                $nome = trim((string) ($item['nome'] ?? ''));
                if ($nome === '') {
                    $nome = 'Menu';
                }
                $filhosOut = [];
                $filhos = $item['filhos'] ?? [];
                if (!is_array($filhos)) {
                    $filhos = [];
                }
                foreach ($filhos as $filho) {
                    if (!is_array($filho) || (string) ($filho['tipo'] ?? '') !== 'link') {
                        continue;
                    }
                    $fk = (string) ($filho['chave'] ?? '');
                    if ($fk === '' || !isset($chavesOk[$fk]) || isset($usados[$fk])) {
                        continue;
                    }
                    if (($catalogo[$fk]['tipo'] ?? '') === 'grupo') {
                        continue;
                    }
                    $usados[$fk] = true;
                    $fnome = trim((string) ($filho['nome'] ?? ''));
                    $filhosOut[] = [
                        'tipo' => 'link',
                        'chave' => $fk,
                        'nome' => $fnome,
                        'visivel' => !isset($filho['visivel']) || !empty($filho['visivel']),
                    ];
                }
                $itensOut[] = [
                    'tipo' => 'grupo',
                    'chave' => $chave,
                    'nome' => $nome,
                    'visivel' => !isset($item['visivel']) || !empty($item['visivel']),
                    'filhos' => $filhosOut,
                ];
                continue;
            }

            if ($tipo !== 'link') {
                continue;
            }
            $chave = (string) ($item['chave'] ?? '');
            if ($chave === '' || !isset($chavesOk[$chave]) || isset($usados[$chave])) {
                continue;
            }
            if (($catalogo[$chave]['tipo'] ?? '') === 'grupo') {
                continue;
            }
            $usados[$chave] = true;
            $nome = trim((string) ($item['nome'] ?? ''));
            $itensOut[] = [
                'tipo' => 'link',
                'chave' => $chave,
                'nome' => $nome,
                'visivel' => !isset($item['visivel']) || !empty($item['visivel']),
            ];
        }

        if ($itensOut === []) {
            return null;
        }

        $temLink = false;
        foreach ($itensOut as $it) {
            if (($it['tipo'] ?? '') === 'link') {
                $temLink = true;
                break;
            }
            foreach ($it['filhos'] ?? [] as $f) {
                if (($f['tipo'] ?? '') === 'link') {
                    $temLink = true;
                    break 2;
                }
            }
        }
        if (!$temLink) {
            return null;
        }

        return ['versao' => 1, 'itens' => $itensOut];
    }

    /**
     * @param array<string, mixed> $layout
     * @return array{versao:int,itens:list<array<string,mixed>>}
     */
    public static function normalizar(array $layout): array
    {
        return self::normalizarOuNulo($layout) ?? self::layoutPadrao();
    }

    /**
     * Catálogo completo para a UI (nativos + links custom + apps externos).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function catalogoCompleto(): array
    {
        $out = [];
        foreach (self::catalogoNativo() as $chave => $meta) {
            $out[$chave] = array_merge($meta, [
                'tipo' => 'link',
                'chave' => $chave,
                'origem' => 'nativo',
            ]);
        }

        $links = json_decode((string) LayoutHelper::get('menu_links_submenu', '[]'), true);
        if (!is_array($links)) {
            $links = [];
        }
        foreach ($links as $i => $link) {
            if (!is_array($link) || empty($link['professor'])) {
                continue;
            }
            $nome = trim((string) ($link['nome'] ?? $link['label'] ?? ''));
            $url = trim((string) ($link['url'] ?? ''));
            if ($nome === '' || $url === '') {
                continue;
            }
            $idBruto = trim((string) ($link['id'] ?? ''));
            if ($idBruto === '') {
                $idBruto = 'i' . (int) $i;
            }
            $idSafe = preg_replace('/[^a-zA-Z0-9_\-]/', '', $idBruto) ?? '';
            if ($idSafe === '') {
                $idSafe = 'i' . (int) $i;
            }
            $chave = 'link_custom_' . $idSafe;
            $out[$chave] = [
                'tipo' => 'link',
                'chave' => $chave,
                'nome' => $nome,
                'href' => $url,
                // Cadastrado explicitamente na aba Links → sempre disponível na paleta.
                'modulo' => null,
                'icone' => 'M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1',
                'origem' => 'link_custom',
                'nova_guia' => !empty($link['nova_guia']),
                'link_id' => $idSafe,
            ];
        }

        $apps = json_decode((string) LayoutHelper::get('external_apps_links', '[]'), true);
        if (!is_array($apps)) {
            $apps = [];
        }
        $temAppProfessor = false;
        foreach ($apps as $idx => $app) {
            if (!is_array($app)) {
                continue;
            }
            $id = trim((string) ($app['id'] ?? ''));
            if ($id === '') {
                $id = 'idx' . (int) $idx;
            }
            $nome = trim((string) ($app['nome'] ?? $app['label'] ?? $id));
            $url = trim((string) ($app['url'] ?? ''));
            if ($url === '' && empty($app['id'])) {
                continue;
            }
            $normalizedApp = strtolower((string) ($app['app'] ?? $id));
            $normalizedNome = strtolower($nome);
            $isEducaHits = str_contains($normalizedApp, 'educahits')
                || str_contains($normalizedApp, 'educa-hits')
                || str_contains($normalizedApp, 'educa_hits')
                || str_contains($normalizedNome, 'educahits')
                || str_contains($normalizedNome, 'educa hits')
                || str_contains(strtolower($id), 'educahits');
            if ($isEducaHits) {
                continue;
            }
            $showProfessor = !empty($app['professor']);
            $isTudinha = str_contains($normalizedNome, 'tudinha')
                || str_contains(strtolower($id), 'tudinha')
                || str_contains($normalizedApp, 'tudinha');
            if ($isTudinha && !$showProfessor) {
                continue;
            }
            if (!$showProfessor) {
                continue;
            }
            if (!$isTudinha) {
                $temAppProfessor = true;
            }
            $chave = 'ext_' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
            if ($chave === 'ext_') {
                continue;
            }
            $metaApp = [
                'tipo' => 'link',
                'chave' => $chave,
                'nome' => $isTudinha ? 'Tudinha' : ($nome !== '' ? $nome : $id),
                'href' => '/external-apps/abrir/' . rawurlencode((string) ($app['id'] ?? $id)),
                'modulo' => null,
                'icone' => 'M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14',
                'origem' => 'app_externo',
                'app_id' => (string) ($app['id'] ?? $id),
                'nova_guia' => !empty($app['nova_guia']),
                'menu_icone' => (string) ($app['menu_icone'] ?? 'link'),
            ];
            if ($isTudinha || str_contains(strtolower($id), 'educaprof') || str_contains($normalizedNome, 'educa prof')) {
                $metaApp['icone_img'] = '/public/assets/educaprof-icone-v3.png';
            }
            $out[$chave] = $metaApp;
        }
        if (!$temAppProfessor) {
            $out['ext_educaprof'] = [
                'tipo' => 'link',
                'chave' => 'ext_educaprof',
                'nome' => 'Educa Prof',
                'href' => '/external-apps/abrir/educaprof',
                'modulo' => null,
                'icone' => 'M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14',
                'origem' => 'app_externo',
                'app_id' => 'educaprof',
                'nova_guia' => true,
                'icone_img' => '/public/assets/educaprof-icone-v3.png',
            ];
        }

        return $out;
    }

    /**
     * @return array{versao:int,itens:list<array<string,mixed>>}
     */
    public static function layoutPadrao(): array
    {
        $colagNome = trim((string) LayoutHelper::get('menu_colag_nome', 'Colag'));
        if ($colagNome === '') {
            $colagNome = 'Colag';
        }

        $link = static function (string $chave, string $padraoNome): array {
            return [
                'tipo' => 'link',
                'chave' => $chave,
                'nome' => $padraoNome,
                'visivel' => true,
            ];
        };

        $catalogo = self::catalogoCompleto();
        $filhosColag = [
            $link('expo_colag', 'Expo Colag'),
            $link('planos_aula', 'Planos de Aula'),
            $link('diarios', 'Diários de Classe'),
            $link('conselho', 'Conselho de Classe'),
            $link('jornadas', 'Jornada do Aluno'),
            $link('provas', 'Provas Online'),
            $link('provas_bimestral', 'Provas Bimestral'),
            $link('questoes', 'Questões'),
            $link('arquivos', 'Arquivos'),
            $link('educaflow', 'EducaFlow'),
            $link('meu_material', 'MeuMaterial'),
            $link('minha_apostila', 'Minha Apostila'),
            $link('redacao_listagem', 'Propostas de Redação'),
            $link('redacao_relatorio', 'Relatório de Redação'),
            $link('comunicacao_pais', 'Recados aos pais'),
            $link('educaclub', 'EducaClub'),
            $link('mural_recados', 'Mural de Recados'),
        ];

        $itensRaiz = [
            $link('dashboard', 'Dashboard'),
            $link('biblioteca', 'Biblioteca'),
            $link('grade_horaria', 'Minha grade'),
            $link('minha_carteira', 'Minha Carteira'),
            $link('recarregar_tudicoins', 'Recarregar TudiCoins'),
        ];

        foreach ($catalogo as $chave => $meta) {
            $origem = (string) ($meta['origem'] ?? '');
            if ($origem === 'app_externo') {
                $itensRaiz[] = [
                    'tipo' => 'link',
                    'chave' => $chave,
                    'nome' => (string) ($meta['nome'] ?? ''),
                    'visivel' => true,
                ];
            } elseif ($origem === 'link_custom') {
                $filhosColag[] = [
                    'tipo' => 'link',
                    'chave' => $chave,
                    'nome' => (string) ($meta['nome'] ?? ''),
                    'visivel' => true,
                ];
            }
        }

        $itensRaiz[] = $link('ead', 'EducaEAD');
        $itensRaiz[] = [
            'tipo' => 'grupo',
            'chave' => 'grupo_colag',
            'nome' => $colagNome,
            'visivel' => true,
            'filhos' => $filhosColag,
        ];
        $itensRaiz[] = $link('gerar_slides', 'Educa Slides');
        $itensRaiz[] = $link('tutoriais', 'Tutoriais');

        $layout = [
            'versao' => 1,
            'itens' => $itensRaiz,
        ];

        return self::filtrarMontagemPorModulos($layout) ?? $layout;
    }

    /**
     * Remove links cujo módulo está desligado (grupos vazios somem).
     *
     * @param array{versao?:int,itens?:list<array<string,mixed>>} $layout
     * @return array{versao:int,itens:list<array<string,mixed>>}|null
     */
    public static function filtrarMontagemPorModulos(array $layout): ?array
    {
        $catalogo = self::catalogoCompleto();
        $itensOut = [];

        foreach ($layout['itens'] ?? [] as $item) {
            if (!is_array($item)) {
                continue;
            }
            if (($item['tipo'] ?? '') === 'grupo') {
                $filhosOut = [];
                foreach ($item['filhos'] ?? [] as $filho) {
                    if (!is_array($filho) || (string) ($filho['tipo'] ?? '') !== 'link') {
                        continue;
                    }
                    $chave = (string) ($filho['chave'] ?? '');
                    $meta = $catalogo[$chave] ?? null;
                    if ($meta === null || !self::moduloDisponivel($meta)) {
                        continue;
                    }
                    $filhosOut[] = $filho;
                }
                if ($filhosOut === []) {
                    continue;
                }
                $itensOut[] = array_merge($item, ['filhos' => $filhosOut]);
                continue;
            }
            if ((string) ($item['tipo'] ?? '') !== 'link') {
                continue;
            }
            $chave = (string) ($item['chave'] ?? '');
            $meta = $catalogo[$chave] ?? null;
            if ($meta === null || !self::moduloDisponivel($meta)) {
                continue;
            }
            $itensOut[] = $item;
        }

        if ($itensOut === []) {
            return null;
        }

        return ['versao' => 1, 'itens' => $itensOut];
    }

    /**
     * Montagem para a UI admin: só itens com módulo habilitado.
     *
     * @return array{versao:int,itens:list<array<string,mixed>>}
     */
    public static function lerMontagemParaAdmin(): array
    {
        $filtrada = self::filtrarMontagemPorModulos(self::lerMontagem());

        return $filtrada ?? ['versao' => 1, 'itens' => []];
    }

    /**
     * Itens da montagem com meta do catálogo, filtrados por visibilidade de montagem + módulo.
     *
     * @return list<array<string, mixed>>
     */
    public static function arvoreParaRender(bool $incluirOcultos = false): array
    {
        $montagem = self::lerMontagem();
        $catalogo = self::catalogoCompleto();
        $out = [];

        foreach ($montagem['itens'] as $item) {
            if (!$incluirOcultos && empty($item['visivel'])) {
                continue;
            }
            if (($item['tipo'] ?? '') === 'grupo') {
                $filhos = [];
                foreach ($item['filhos'] ?? [] as $filho) {
                    if (!$incluirOcultos && empty($filho['visivel'])) {
                        continue;
                    }
                    $chave = (string) ($filho['chave'] ?? '');
                    $meta = $catalogo[$chave] ?? null;
                    if ($meta === null || !self::moduloDisponivel($meta)) {
                        continue;
                    }
                    $filhos[] = array_merge($meta, [
                        'nome_exibir' => self::nomeExibir($filho, $meta),
                        'visivel_montagem' => !empty($filho['visivel']),
                    ]);
                }
                if ($filhos === [] && !$incluirOcultos) {
                    continue;
                }
                $out[] = [
                    'tipo' => 'grupo',
                    'chave' => (string) ($item['chave'] ?? ''),
                    'nome_exibir' => trim((string) ($item['nome'] ?? '')) !== '' ? (string) $item['nome'] : 'Menu',
                    'visivel_montagem' => !empty($item['visivel']),
                    'filhos' => $filhos,
                ];
                continue;
            }

            $chave = (string) ($item['chave'] ?? '');
            $meta = $catalogo[$chave] ?? null;
            if ($meta === null || !self::moduloDisponivel($meta)) {
                continue;
            }
            $out[] = array_merge($meta, [
                'tipo' => 'link',
                'nome_exibir' => self::nomeExibir($item, $meta),
                'visivel_montagem' => !empty($item['visivel']),
            ]);
        }

        return $out;
    }

    /**
     * Lista plana do catálogo para a paleta admin (com flag no_canvas).
     *
     * @return list<array<string, mixed>>
     */
    public static function catalogoParaAdmin(): array
    {
        $montagem = self::lerMontagemParaAdmin();
        $noCanvas = [];
        foreach ($montagem['itens'] as $item) {
            if (($item['tipo'] ?? '') === 'grupo') {
                foreach ($item['filhos'] ?? [] as $filho) {
                    if (!empty($filho['visivel'])) {
                        $noCanvas[(string) ($filho['chave'] ?? '')] = true;
                    }
                }
            } elseif (!empty($item['visivel'])) {
                $noCanvas[(string) ($item['chave'] ?? '')] = true;
            }
        }

        $out = [];
        foreach (self::catalogoCompleto() as $chave => $meta) {
            if (!self::moduloDisponivel($meta)) {
                continue;
            }
            $out[] = array_merge($meta, [
                'no_canvas' => isset($noCanvas[$chave]),
                'modulo_ok' => true,
            ]);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $meta
     */
    public static function moduloDisponivel(array $meta): bool
    {
        if (($meta['gate_extra'] ?? '') === 'comunicacao_pais') {
            return (string) LayoutHelper::get('module_professor_comunicacao_pais', '0') === '1';
        }

        $modulo = $meta['modulo'] ?? null;
        if ($modulo === null || $modulo === '') {
            return true;
        }

        if ($modulo === 'creditos_comprar_prof' || $modulo === 'creditos_carteira_prof') {
            return (string) LayoutHelper::get('creditos_habilitado', '0') === '1';
        }
        if ($modulo === 'module_professor_planos_aula') {
            return (string) LayoutHelper::get('module_professor_planos_aula', '1') === '1';
        }
        if ($modulo === 'module_professor_arquivos') {
            return (string) LayoutHelper::get('module_professor_arquivos', '1') === '1';
        }
        if ($modulo === 'module_professor_apostilas') {
            return (string) LayoutHelper::get('module_professor_apostilas', '1') === '1';
        }
        if ($modulo === 'jornadas_prof') {
            return FeatureGate::isModuleEnabled('jornadas')
                && (string) LayoutHelper::get('module_professor_jornadas', '1') === '1';
        }
        if ($modulo === 'professor_provas_gate') {
            return (string) LayoutHelper::get('module_professor_provas', '1') === '1'
                || LayoutHelper::isModuleEnabled('eventos_avaliativos');
        }
        if ($modulo === 'redacao_prof') {
            return (string) LayoutHelper::get('module_redacao_configuravel', '1') === '1'
                && (string) LayoutHelper::get('module_professor_redacao_configuravel', '1') === '1';
        }

        return LayoutHelper::isModuleEnabled((string) $modulo);
    }

    /**
     * @param array<string, mixed> $item
     * @param array<string, mixed> $meta
     */
    private static function nomeExibir(array $item, array $meta): string
    {
        $n = trim((string) ($item['nome'] ?? ''));
        if ($n !== '') {
            return $n;
        }

        return (string) ($meta['nome'] ?? $item['chave'] ?? '');
    }

    private static function sanitizarChaveGrupo(string $chave): string
    {
        $chave = strtolower(trim($chave));
        $chave = preg_replace('/[^a-z0-9_]/', '', $chave) ?? '';
        if ($chave === '') {
            return '';
        }
        if (strpos($chave, 'grupo_') !== 0) {
            $chave = 'grupo_' . $chave;
        }

        return $chave;
    }
}
