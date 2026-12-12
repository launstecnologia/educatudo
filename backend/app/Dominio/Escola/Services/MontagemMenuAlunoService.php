<?php

namespace App\Dominio\Escola\Services;

use App\Core\FeatureGate;
use App\Core\LayoutHelper;

/**
 * Montagem livre do menu lateral do aluno (árvore em config_layout).
 */
class MontagemMenuAlunoService
{
    public const CHAVE_CONFIG = 'menu_montagem_aluno';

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
                'nome' => 'Inicial',
                'href' => '/dashboard',
                'modulo' => null,
                'icone' => 'M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2H5a2 2 0 00-2-2z',
                'active' => 'dashboard',
                'raiz' => true,
            ],
            'grade_horaria' => [
                'nome' => 'Grade horária',
                'href' => '/grade-horaria',
                'modulo' => null,
                'icone' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                'active' => 'grade_horaria',
                'raiz' => true,
            ],
            'carteirinha' => [
                'nome' => 'Carteirinha',
                'href' => '/aluno/carteirinha',
                'modulo' => 'carteirinha',
                'icone' => 'M10 6H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V8a2 2 0 00-2-2h-5m-4 0V5a2 2 0 114 0v1m-4 0a2 2 0 104 0m-5 8a2 2 0 100-4 2 2 0 000 4zm0 0c1.306 0 2.417.835 2.83 2M9 14a3.001 3.001 0 00-2.83 2M15 11h3m-3 4h2',
                'active' => 'carteirinha',
                'raiz' => true,
                'gate_extra' => 'carteirinha_escola',
            ],
            'agenda' => [
                'nome' => 'Agenda',
                'href' => '/agenda',
                'modulo' => null,
                'icone' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
                'active' => 'agenda',
                'raiz' => true,
            ],
            'educashop' => [
                'nome' => 'EducaShop',
                'href' => '/educashop',
                'modulo' => 'educashop_feature',
                'icone' => 'M16 11V7a4 4 0 00-8 0v4M5 9h14l1 12H4L5 9z',
                'active' => 'educashop',
                'raiz' => true,
            ],
            'recarregar_tudicoins' => [
                'nome' => 'Recarregar TudiCoins',
                'href' => '/carteira/comprar',
                'modulo' => 'creditos_comprar',
                'icone' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
                'active' => ['carteira', 'comprar'],
                'raiz' => true,
            ],
            'minha_carteira' => [
                'nome' => 'Minha Carteira',
                'href' => '/carteira',
                'modulo' => 'creditos_carteira',
                'icone' => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z',
                'active' => 'carteira',
                'raiz' => true,
            ],
            // Colag
            'expo_colag' => [
                'nome' => 'Expo Colag',
                'href' => '/expo-colag',
                'modulo' => 'expo_colag',
                'icone' => 'M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10',
            ],
            'arquivos' => [
                'nome' => 'Arquivos',
                'href' => '/aluno/arquivos',
                'modulo' => 'aluno_arquivos',
                'icone' => 'M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z',
            ],
            'recuperacao' => [
                'nome' => 'Recuperação',
                'href' => '/aluno/recuperacao',
                'modulo' => 'aluno_recuperacao',
                'icone' => 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
            ],
            'educaflow' => [
                'nome' => 'EducaFlow',
                'href' => '/chat-professor',
                'modulo' => 'chat_professor',
                'icone' => 'M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z',
            ],
            'jornada_redacao' => [
                'nome' => 'Jornada da Redação',
                'href' => '/jornada-redacao',
                'modulo' => 'jornada_redacao',
                'icone' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z',
            ],
            'jornada_aluno' => [
                'nome' => 'Jornada do Aluno',
                'href' => '/jornadas',
                'modulo' => 'jornadas',
                'icone' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            ],
            'meu_material' => [
                'nome' => 'MeuMaterial',
                'href' => '/aluno/apostilas-ia',
                'modulo' => 'aluno_apostilas',
                'icone' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13',
            ],
            'resultados' => [
                'nome' => 'Resultados',
                'href' => '/notas-boletins#notas',
                'modulo' => 'aluno_provas',
                'icone' => 'M9 17v-6m3 6V7m3 10v-4m4 6H5a2 2 0 01-2-2V5a2 2 0 012-2h14a2 2 0 012 2v12a2 2 0 01-2 2z',
                'active' => 'notas_boletins',
            ],
            'plano_aula' => [
                'nome' => 'Plano de Aula',
                'href' => '/aluno/planos-aula',
                'modulo' => 'aluno_planos_aula',
                'icone' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            ],
            'prova_online' => [
                'nome' => 'Prova Online',
                'href' => '/aluno/provas',
                'modulo' => 'aluno_provas',
                'icone' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
            ],
            // Entretenimento
            'noticias' => [
                'nome' => 'Notícias',
                'href' => '/dashboard#noticias',
                'modulo' => null,
                'icone' => 'M19 20H5a2 2 0 01-2-2V6a2 2 0 012-2h10a2 2 0 012 2v1m2 13a2 2 0 01-2-2V7m2 13a2 2 0 002-2V9a2 2 0 00-2-2h-2m-4-3H9M7 16h6M7 8h6v4H7V8z',
            ],
            // Estudo
            'aulas_online' => [
                'nome' => 'Aulas Online',
                'href' => '/aluno/aulas-online',
                'modulo' => 'aulas_online',
                'icone' => 'M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z',
            ],
            'drive' => [
                'nome' => 'EducaDrive',
                'href' => '/drive',
                'modulo' => 'drive',
                'icone' => 'M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z',
            ],
            'aluno_minicursos' => [
                'nome' => 'MiniCursos',
                'href' => '/minicursos',
                'modulo' => 'aluno_minicursos',
                'icone' => 'M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.746 0 3.332.477 4.5 1.253v13',
            ],
            'exercicios' => [
                'nome' => 'Exercícios',
                'href' => '/exercicios-personalizados/minhas-listas',
                'modulo' => 'exercicios_ia',
                'icone' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4',
            ],
            'forum' => [
                'nome' => 'EducaForum',
                'href' => '/forum',
                'modulo' => 'forum',
                'icone' => 'M17 8h2a2 2 0 012 2v6a2 2 0 01-2 2h-2v4l-4-4H9a1.994 1.994 0 01-1.414-.586m0 0L11 14h4a2 2 0 002-2V6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2v4l.586-.586z',
            ],
            'ead' => [
                'nome' => 'EducaEAD',
                'href' => '/cursos',
                'modulo' => 'ead',
                'icone' => 'M12 14l9-5-9-5-9 5 9 5zm0 0l6.16-3.422a12.083 12.083 0 01.665 6.479A11.952 11.952 0 0012 20.055a11.952 11.952 0 00-6.824-2.998 12.078 12.078 0 01.665-6.479L12 14z',
            ],
            'redacoes' => [
                'nome' => 'Redação',
                'href' => '/redacoes',
                'modulo' => 'redacoes',
                'icone' => 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z',
            ],
            'simulados' => [
                'nome' => 'Simulados',
                'href' => '/simulados',
                'modulo' => 'simulados',
                'icone' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01',
            ],
            // Sistema
            'notificacoes' => [
                'nome' => 'Notificações',
                'href' => '/notifications',
                'modulo' => null,
                'icone' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9',
                'active' => 'notifications',
            ],
            'suporte' => [
                'nome' => 'Suporte',
                'href' => '/tickets',
                'modulo' => null,
                'icone' => 'M18.364 5.636l-3.536 3.536m0 5.656l3.536 3.536M9.172 9.172L5.636 5.636m3.536 9.192l-3.536 3.536M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-5 0a4 4 0 11-8 0 4 4 0 018 0z',
                'active' => 'tickets',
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
            if (!is_array($link) || empty($link['aluno'])) {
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
            $chave = 'ext_' . preg_replace('/[^a-zA-Z0-9_\-]/', '', $id);
            if ($chave === 'ext_') {
                continue;
            }
            $out[$chave] = [
                'tipo' => 'link',
                'chave' => $chave,
                'nome' => $nome !== '' ? $nome : $id,
                'href' => '/external-apps/abrir/' . rawurlencode((string) ($app['id'] ?? $id)),
                'modulo' => null,
                'icone' => 'M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14',
                'origem' => 'app_externo',
                'app_id' => (string) ($app['id'] ?? $id),
                'nova_guia' => !empty($app['nova_guia']),
                'menu_icone' => (string) ($app['menu_icone'] ?? 'link'),
                'menu_grupo' => (string) ($app['menu_grupo'] ?? 'colag'),
            ];
        }

        return $out;
    }

    /**
     * @return array{versao:int,itens:list<array<string,mixed>>}
     */
    public static function layoutPadrao(): array
    {
        $labels = json_decode((string) LayoutHelper::get('menu_labels', '[]'), true);
        if (!is_array($labels)) {
            $labels = [];
        }
        $nome = static function (string $chave, string $padrao) use ($labels): string {
            $t = trim((string) ($labels[$chave] ?? ''));

            return $t !== '' ? $t : $padrao;
        };

        $colagNome = trim((string) LayoutHelper::get('menu_colag_nome', 'Colag'));
        if ($colagNome === '') {
            $colagNome = 'Colag';
        }

        $estudoOrder = [
            'aulas_online', 'drive', 'aluno_minicursos', 'exercicios', 'forum', 'ead', 'redacoes', 'simulados',
        ];
        $salvoEstudo = json_decode((string) LayoutHelper::get('menu_order_estudo', '[]'), true);
        if (is_array($salvoEstudo) && $salvoEstudo !== []) {
            $final = [];
            foreach ($salvoEstudo as $k) {
                $k = (string) $k;
                if ($k === '_apps_externos') {
                    continue;
                }
                if (in_array($k, $estudoOrder, true) && !in_array($k, $final, true)) {
                    $final[] = $k;
                }
            }
            foreach ($estudoOrder as $k) {
                if (!in_array($k, $final, true)) {
                    $final[] = $k;
                }
            }
            $estudoOrder = $final;
        }

        $link = static function (string $chave, string $padraoNome) use ($nome): array {
            return [
                'tipo' => 'link',
                'chave' => $chave,
                'nome' => $nome($chave, $padraoNome),
                'visivel' => true,
            ];
        };

        $catalogo = self::catalogoCompleto();
        $filhosColag = [
            $link('expo_colag', 'Expo Colag'),
            $link('arquivos', 'Arquivos'),
            $link('recuperacao', 'Recuperação'),
            $link('educaflow', 'EducaFlow'),
            $link('jornada_redacao', 'Jornada da Redação'),
            $link('jornada_aluno', 'Jornada do Aluno'),
            $link('meu_material', 'MeuMaterial'),
            $link('resultados', 'Resultados'),
            $link('plano_aula', 'Plano de Aula'),
            $link('prova_online', 'Prova Online'),
        ];
        $filhosEntretenimento = [
            $link('noticias', 'Notícias'),
        ];
        $filhosEstudo = [];
        foreach ($estudoOrder as $k) {
            $meta = self::catalogoNativo()[$k] ?? null;
            if ($meta === null) {
                continue;
            }
            $filhosEstudo[] = $link($k, (string) $meta['nome']);
        }
        $filhosSistema = [
            $link('notificacoes', 'Notificações'),
            $link('suporte', 'Suporte'),
        ];

        foreach ($catalogo as $chave => $meta) {
            $origem = (string) ($meta['origem'] ?? '');
            if ($origem === 'link_custom') {
                $filhosColag[] = [
                    'tipo' => 'link',
                    'chave' => $chave,
                    'nome' => (string) ($meta['nome'] ?? ''),
                    'visivel' => true,
                ];
            } elseif ($origem === 'app_externo') {
                $grupo = (string) ($meta['menu_grupo'] ?? 'colag');
                $item = [
                    'tipo' => 'link',
                    'chave' => $chave,
                    'nome' => (string) ($meta['nome'] ?? ''),
                    'visivel' => true,
                ];
                if ($grupo === 'entretenimento') {
                    $filhosEntretenimento[] = $item;
                } elseif ($grupo === 'estudo') {
                    $filhosEstudo[] = $item;
                } elseif ($grupo === 'sistema') {
                    $filhosSistema[] = $item;
                } else {
                    $filhosColag[] = $item;
                }
            }
        }

        $layout = [
            'versao' => 1,
            'itens' => [
                $link('dashboard', 'Inicial'),
                $link('grade_horaria', 'Grade horária'),
                $link('carteirinha', 'Carteirinha'),
                $link('agenda', 'Agenda'),
                [
                    'tipo' => 'grupo',
                    'chave' => 'grupo_colag',
                    'nome' => $colagNome,
                    'visivel' => true,
                    'filhos' => $filhosColag,
                ],
                $link('educashop', 'EducaShop'),
                $link('recarregar_tudicoins', 'Recarregar TudiCoins'),
                [
                    'tipo' => 'grupo',
                    'chave' => 'grupo_entretenimento',
                    'nome' => 'Entretenimento',
                    'visivel' => true,
                    'filhos' => $filhosEntretenimento,
                ],
                [
                    'tipo' => 'grupo',
                    'chave' => 'grupo_estudo',
                    'nome' => 'Estudo',
                    'visivel' => true,
                    'filhos' => $filhosEstudo,
                ],
                $link('minha_carteira', 'Minha Carteira'),
                [
                    'tipo' => 'grupo',
                    'chave' => 'grupo_sistema',
                    'nome' => 'Sistema',
                    'visivel' => true,
                    'filhos' => $filhosSistema,
                ],
            ],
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
        $modulo = $meta['modulo'] ?? null;
        if ($modulo === null || $modulo === '') {
            if (($meta['gate_extra'] ?? '') === 'carteirinha_escola') {
                return LayoutHelper::isModuleEnabled('carteirinha')
                    && class_exists(\App\Modulos\Carteirinha\Services\CarteirinhaService::class)
                    && \App\Modulos\Carteirinha\Services\CarteirinhaService::escolaUsa();
            }

            return true;
        }

        if ($modulo === 'educashop_feature') {
            return FeatureGate::isModuleEnabled('educashop');
        }
        if ($modulo === 'creditos_comprar') {
            return (string) LayoutHelper::get('creditos_habilitado', '0') === '1'
                && method_exists(LayoutHelper::class, 'creditosExibirMenuComprarAluno')
                && LayoutHelper::creditosExibirMenuComprarAluno();
        }
        if ($modulo === 'creditos_carteira') {
            return (string) LayoutHelper::get('creditos_habilitado', '0') === '1'
                && method_exists(LayoutHelper::class, 'creditosExibirMenuCarteiraAluno')
                && LayoutHelper::creditosExibirMenuCarteiraAluno();
        }
        if ($modulo === 'jornada_redacao') {
            return LayoutHelper::isModuleEnabled('redacao_configuravel')
                && LayoutHelper::isModuleEnabled('aluno_redacao_configuravel');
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
