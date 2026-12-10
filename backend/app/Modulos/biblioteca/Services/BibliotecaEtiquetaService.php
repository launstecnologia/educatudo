<?php

namespace App\Modulos\Biblioteca\Services;

use App\Modulos\Biblioteca\Models\BibliotecaModel;

class BibliotecaEtiquetaService
{
    /** Máximo de exemplares listados e impressos de uma vez. */
    public const LIMITE = 200;

    private BibliotecaModel $model;

    public function __construct(?BibliotecaModel $model = null)
    {
        $this->model = $model ?? new BibliotecaModel();
    }

    public function pronta(): bool
    {
        $row = $this->model->db()->fetch("SHOW TABLES LIKE 'biblioteca_etiqueta_modelos'");

        return is_array($row);
    }

    /**
     * @return array<string, mixed>
     */
    public function config(?int $bibliotecaId, string $nomeEscola, string $nomeBiblioteca): array
    {
        $base = [
            'modelo_id' => 0,
            'modelo' => BibliotecaEtiquetaFolha::cc182(),
            'nome_escola' => $nomeEscola,
            'nome_biblioteca' => $nomeBiblioteca,
            'logo_caminho' => '',
            'mostrar_nome_escola' => 1,
            'mostrar_nome_biblioteca' => 1,
            'mostrar_logo' => 1,
            'mostrar_faixa_cor' => 1,
            'imprimir_nome_cor' => 0,
            'largura_lombada_mm' => 30.0,
            'ajuste_x_mm' => 0.0,
            'ajuste_y_mm' => 0.0,
        ];
        if (!$this->pronta() || $bibliotecaId === null || $bibliotecaId <= 0) {
            return $base;
        }
        $row = $this->model->db()->fetch(
            'SELECT c.*, m.nome, m.papel_largura_mm, m.papel_altura_mm, m.colunas, m.linhas,
                    m.etiqueta_largura_mm, m.etiqueta_altura_mm, m.margem_sup_mm, m.margem_esq_mm,
                    m.espaco_col_mm, m.espaco_lin_mm
             FROM biblioteca_etiqueta_config c
             INNER JOIN biblioteca_etiqueta_modelos m ON m.id = c.modelo_id
             WHERE c.biblioteca_id = :id',
            ['id' => $bibliotecaId]
        );
        if (!is_array($row)) {
            $modelo = $this->model->db()->fetch('SELECT id FROM biblioteca_etiqueta_modelos ORDER BY id LIMIT 1');
            $base['modelo_id'] = (int) ($modelo['id'] ?? 0);

            return $base;
        }
        if (trim((string) ($row['nome_escola'] ?? '')) !== '') {
            $base['nome_escola'] = (string) $row['nome_escola'];
        }
        if (trim((string) ($row['nome_biblioteca'] ?? '')) !== '') {
            $base['nome_biblioteca'] = (string) $row['nome_biblioteca'];
        }
        foreach (['mostrar_nome_escola', 'mostrar_nome_biblioteca', 'mostrar_logo', 'mostrar_faixa_cor', 'imprimir_nome_cor'] as $flag) {
            $base[$flag] = (int) ($row[$flag] ?? $base[$flag]);
        }
        $base['logo_caminho'] = (string) ($row['logo_caminho'] ?? '');
        $base['largura_lombada_mm'] = (float) $row['largura_lombada_mm'];
        $base['ajuste_x_mm'] = (float) $row['ajuste_x_mm'];
        $base['ajuste_y_mm'] = (float) $row['ajuste_y_mm'];
        $base['modelo_id'] = (int) $row['modelo_id'];
        $base['modelo'] = [
            'nome' => (string) $row['nome'],
            'papel_largura_mm' => (float) $row['papel_largura_mm'],
            'papel_altura_mm' => (float) $row['papel_altura_mm'],
            'colunas' => (int) $row['colunas'],
            'linhas' => (int) $row['linhas'],
            'etiqueta_largura_mm' => (float) $row['etiqueta_largura_mm'],
            'etiqueta_altura_mm' => (float) $row['etiqueta_altura_mm'],
            'margem_sup_mm' => (float) $row['margem_sup_mm'],
            'margem_esq_mm' => (float) $row['margem_esq_mm'],
            'espaco_col_mm' => (float) $row['espaco_col_mm'],
            'espaco_lin_mm' => (float) $row['espaco_lin_mm'],
        ];

        return $base;
    }

    public function modelos(): array
    {
        if (!$this->pronta()) {
            return [];
        }

        return $this->model->db()->fetchAll('SELECT id, nome FROM biblioteca_etiqueta_modelos ORDER BY nome');
    }

    /**
     * @param array<string, mixed> $post
     * @return array{ok: bool, erro?: string}
     */
    public function salvarConfig(int $bibliotecaId, array $post, ?array $logo, string $nomeEscola, string $nomeBiblioteca): array
    {
        if (!$this->pronta()) {
            return ['ok' => false, 'erro' => 'Atualize o banco para configurar a etiqueta.'];
        }
        $modeloId = (int) ($post['modelo_id'] ?? 0);
        $modelo = $this->model->db()->fetch('SELECT id FROM biblioteca_etiqueta_modelos WHERE id = :id', ['id' => $modeloId]);
        if (!is_array($modelo)) {
            return ['ok' => false, 'erro' => 'Escolha o modelo da folha.'];
        }
        $atual = $this->config($bibliotecaId, $nomeEscola, $nomeBiblioteca);
        $caminho = (string) ($atual['logo_caminho'] ?? '');
        if ($logo !== null && (int) ($logo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $enviado = $this->guardarLogo($logo);
            if (empty($enviado['ok'])) {
                return $enviado;
            }
            $caminho = (string) $enviado['caminho'];
        }
        $lombada = max(20, min(40, (float) str_replace(',', '.', (string) ($post['largura_lombada_mm'] ?? 30))));
        $ajusteX = max(-10, min(10, (float) str_replace(',', '.', (string) ($post['ajuste_x_mm'] ?? 0))));
        $ajusteY = max(-10, min(10, (float) str_replace(',', '.', (string) ($post['ajuste_y_mm'] ?? 0))));
        $dados = [
            'biblioteca_id' => $bibliotecaId,
            'modelo_id' => $modeloId,
            'nome_escola' => $this->nulo($post['nome_escola'] ?? ''),
            'nome_biblioteca' => $this->nulo($post['nome_biblioteca'] ?? ''),
            'logo_caminho' => $caminho !== '' ? $caminho : null,
            'mostrar_nome_escola' => empty($post['mostrar_nome_escola']) ? 0 : 1,
            'mostrar_nome_biblioteca' => empty($post['mostrar_nome_biblioteca']) ? 0 : 1,
            'mostrar_logo' => empty($post['mostrar_logo']) ? 0 : 1,
            'mostrar_faixa_cor' => empty($post['mostrar_faixa_cor']) ? 0 : 1,
            'imprimir_nome_cor' => empty($post['imprimir_nome_cor']) ? 0 : 1,
            'largura_lombada_mm' => $lombada,
            'ajuste_x_mm' => $ajusteX,
            'ajuste_y_mm' => $ajusteY,
        ];
        $existe = $this->model->db()->fetch(
            'SELECT biblioteca_id FROM biblioteca_etiqueta_config WHERE biblioteca_id = :id',
            ['id' => $bibliotecaId]
        );
        if (is_array($existe)) {
            $this->model->db()->query(
                'UPDATE biblioteca_etiqueta_config SET
                    modelo_id = :modelo_id, nome_escola = :nome_escola, nome_biblioteca = :nome_biblioteca,
                    logo_caminho = :logo_caminho, mostrar_nome_escola = :mostrar_nome_escola,
                    mostrar_nome_biblioteca = :mostrar_nome_biblioteca, mostrar_logo = :mostrar_logo,
                    mostrar_faixa_cor = :mostrar_faixa_cor, imprimir_nome_cor = :imprimir_nome_cor,
                    largura_lombada_mm = :largura_lombada_mm, ajuste_x_mm = :ajuste_x_mm, ajuste_y_mm = :ajuste_y_mm
                 WHERE biblioteca_id = :biblioteca_id',
                $dados
            );
        } else {
            $this->model->db()->insert(
                'INSERT INTO biblioteca_etiqueta_config
                    (biblioteca_id, modelo_id, nome_escola, nome_biblioteca, logo_caminho, mostrar_nome_escola,
                     mostrar_nome_biblioteca, mostrar_logo, mostrar_faixa_cor, imprimir_nome_cor,
                     largura_lombada_mm, ajuste_x_mm, ajuste_y_mm)
                 VALUES
                    (:biblioteca_id, :modelo_id, :nome_escola, :nome_biblioteca, :logo_caminho, :mostrar_nome_escola,
                     :mostrar_nome_biblioteca, :mostrar_logo, :mostrar_faixa_cor, :imprimir_nome_cor,
                     :largura_lombada_mm, :ajuste_x_mm, :ajuste_y_mm)',
                $dados
            );
        }

        return ['ok' => true];
    }

    /**
     * @param list<int> $ids
     * @return array{ok: bool, erro?: string, binario?: string}
     */
    public function pdf(array $ids, int $posicao, ?int $bibliotecaId, array $config, bool $teste, array $quantidades = []): array
    {
        $modelo = $config['modelo'] ?? BibliotecaEtiquetaFolha::cc182();
        $porFolha = BibliotecaEtiquetaFolha::porFolha($modelo);
        if ($teste) {
            $paginas = [array_fill(0, $porFolha, null)];
            $binario = BibliotecaEtiquetaPdf::binario($modelo, $paginas, [], $config, '', true);

            return ['ok' => true, 'binario' => $binario];
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === [] || count($ids) > self::LIMITE) {
            return ['ok' => false, 'erro' => 'Selecione de 1 a 200 exemplares.'];
        }
        $itens = [];
        foreach ($this->exemplares($ids, $bibliotecaId) as $exemplar) {
            $itens[(int) $exemplar['id']] = BibliotecaEtiquetaFolha::conteudo($exemplar, $config);
        }
        if ($itens === []) {
            return ['ok' => false, 'erro' => 'Nenhum exemplar desta biblioteca.'];
        }
        $ordenados = [];
        foreach ($ids as $id) {
            if (isset($itens[$id])) {
                $ordenados[] = $id;
            }
        }
        $paginas = BibliotecaEtiquetaFolha::paginas(BibliotecaEtiquetaFolha::repetir($ordenados, $quantidades), $posicao, $porFolha);

        return [
            'ok' => true,
            'binario' => BibliotecaEtiquetaPdf::binario($modelo, $paginas, $itens, $config, $this->logoData((string) ($config['logo_caminho'] ?? '')), false),
        ];
    }

    /**
     * @param list<int> $ids
     */
    public function enfileirar(array $ids, int $bibliotecaId, int $operadorId): int
    {
        if (!$this->pronta()) {
            return 0;
        }
        $n = 0;
        foreach ($this->exemplares($ids, $bibliotecaId) as $exemplar) {
            $aberto = $this->model->db()->fetch(
                'SELECT id FROM biblioteca_fila_impressao
                 WHERE biblioteca_id = :biblioteca AND exemplar_id = :exemplar AND impresso_em IS NULL LIMIT 1',
                ['biblioteca' => $bibliotecaId, 'exemplar' => (int) $exemplar['id']]
            );
            if (is_array($aberto)) {
                continue;
            }
            $this->model->db()->insert(
                'INSERT INTO biblioteca_fila_impressao (biblioteca_id, exemplar_id, adicionado_por) VALUES (:biblioteca, :exemplar, :operador)',
                ['biblioteca' => $bibliotecaId, 'exemplar' => (int) $exemplar['id'], 'operador' => $operadorId > 0 ? $operadorId : null]
            );
            $n++;
        }

        return $n;
    }

    /**
     * @param list<int> $ids
     */
    public function removerFila(array $ids, int $bibliotecaId): void
    {
        foreach (array_map('intval', $ids) as $id) {
            if ($id <= 0) {
                continue;
            }
            $this->model->db()->query(
                'DELETE FROM biblioteca_fila_impressao WHERE id = :id AND biblioteca_id = :biblioteca AND impresso_em IS NULL',
                ['id' => $id, 'biblioteca' => $bibliotecaId]
            );
        }
    }

    /**
     * @param list<int> $exemplares
     */
    public function marcarImpresso(array $exemplares, int $bibliotecaId): void
    {
        foreach (array_map('intval', $exemplares) as $id) {
            if ($id <= 0) {
                continue;
            }
            $this->model->db()->query(
                'UPDATE biblioteca_fila_impressao SET impresso_em = NOW()
                 WHERE exemplar_id = :exemplar AND biblioteca_id = :biblioteca AND impresso_em IS NULL',
                ['exemplar' => $id, 'biblioteca' => $bibliotecaId]
            );
        }
    }

    public function listar(string $aba, array $filtros, ?int $bibliotecaId): array
    {
        if ($bibliotecaId === null || $bibliotecaId <= 0) {
            return [];
        }
        if ($aba === 'fila') {
            if (!$this->pronta()) {
                return [];
            }

            $numero = $this->model->temNumeroExemplar() ? 'ex.numero_exemplar' : 'NULL AS numero_exemplar';
            [$extras, $juncao] = $this->colunasCor();

            return $this->comCor($this->model->db()->fetchAll(
                'SELECT f.id AS fila_id, ex.id, ex.tombo, ' . $numero . ', o.titulo' . $extras . '
                 FROM biblioteca_fila_impressao f
                 INNER JOIN biblioteca_exemplares ex ON ex.id = f.exemplar_id
                 INNER JOIN biblioteca_obras o ON o.id = ex.obra_id' . $juncao . '
                 WHERE f.biblioteca_id = :biblioteca AND f.impresso_em IS NULL
                 ORDER BY f.id',
                ['biblioteca' => $bibliotecaId]
            ), $bibliotecaId);
        }
        [$where, $params] = self::criterio($aba, $filtros, $bibliotecaId, $this->model->temEscopo(), $this->model->temColuna('biblioteca_exemplares', 'biblioteca_id'));

        $numero = $this->model->temNumeroExemplar() ? 'ex.numero_exemplar' : 'NULL AS numero_exemplar';
        $ordem = $this->model->temNumeroExemplar() ? 'o.titulo, ex.numero_exemplar, ex.tombo' : 'o.titulo, ex.tombo';

        [$extras, $juncao] = $this->colunasCor();

        return $this->comCor($this->model->db()->fetchAll(
            'SELECT ex.id, ex.tombo, ' . $numero . ', o.titulo' . $extras . '
             FROM biblioteca_exemplares ex
             INNER JOIN biblioteca_obras o ON o.id = ex.obra_id' . $juncao . '
             WHERE ex.ativo = 1 AND ' . $where . '
             ORDER BY ' . $ordem . ' LIMIT ' . self::LIMITE,
            $params
        ), $bibliotecaId);
    }

    /**
     * @param list<int> $ids
     * @return list<array<string, mixed>>
     */
    private function exemplares(array $ids, ?int $bibliotecaId): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }
        if (($bibliotecaId === null || $bibliotecaId <= 0) && $this->model->temEscopo()) {
            return [];
        }
        $marcas = [];
        $params = ['biblioteca' => (int) $bibliotecaId];
        foreach ($ids as $indice => $id) {
            $marcas[] = ':id' . $indice;
            $params['id' . $indice] = $id;
        }
        [$extras, $juncao] = $this->colunasCor(', o.autor_entrada, o.cutter');
        $numero = $this->model->temNumeroExemplar() ? 'ex.numero_exemplar' : '1 AS numero_exemplar';
        unset($params['biblioteca']);
        [$escopo, $paramsEscopo] = self::escopo((int) $bibliotecaId, $this->model->temEscopo(), $this->model->temColuna('biblioteca_exemplares', 'biblioteca_id'));

        $linhas = $this->model->db()->fetchAll(
            'SELECT ex.id, ex.tombo, ex.codigo_barras, ' . $numero . ', o.titulo, o.ano_publicacao' . $extras . '
             FROM biblioteca_exemplares ex
             INNER JOIN biblioteca_obras o ON o.id = ex.obra_id' . $juncao . '
             WHERE ex.id IN (' . implode(', ', $marcas) . ') AND ' . $escopo,
            $params + $paramsEscopo
        );
        return $this->comCor($linhas, (int) $bibliotecaId);
    }

    /**
     * Escopo da biblioteca, igual para a lista e para o PDF: exemplar da biblioteca ou,
     * quando o exemplar não tem biblioteca própria, obra da biblioteca. Assim toda cópia
     * que imprime também aparece para marcar.
     *
     * @return array{0: string, 1: array<string, int>}
     */
    public static function escopo(int $bibliotecaId, bool $temEscopo, bool $exemplarTemBiblioteca): array
    {
        if (!$temEscopo) {
            return ['1 = 1', []];
        }
        if ($exemplarTemBiblioteca) {
            return [
                '(ex.biblioteca_id = :biblioteca_ex OR (ex.biblioteca_id IS NULL AND o.biblioteca_id = :biblioteca_obra))',
                ['biblioteca_ex' => $bibliotecaId, 'biblioteca_obra' => $bibliotecaId],
            ];
        }

        return ['o.biblioteca_id = :biblioteca_obra', ['biblioteca_obra' => $bibliotecaId]];
    }

    /**
     * Critério de cada aba da tela de etiquetas (todos, período, tombo, obra por título).
     *
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: array<string, mixed>}
     */
    public static function criterio(string $aba, array $filtros, int $bibliotecaId, bool $temEscopo, bool $exemplarTemBiblioteca): array
    {
        [$where, $params] = self::escopo($bibliotecaId, $temEscopo, $exemplarTemBiblioteca);
        if ($aba === 'periodo') {
            $where .= ' AND ex.data_entrada BETWEEN :inicio AND :fim';
            $params['inicio'] = (string) (($filtros['inicio'] ?? '') ?: '1900-01-01');
            $params['fim'] = (string) (($filtros['fim'] ?? '') ?: '2100-01-01');
        } elseif ($aba === 'tombo') {
            $where .= ' AND ex.tombo >= :de AND ex.tombo <= :ate';
            $params['de'] = strtoupper(trim((string) ($filtros['de'] ?? '')));
            $params['ate'] = strtoupper(trim((string) ($filtros['ate'] ?? '')));
        } elseif ($aba === 'obra') {
            $where .= ' AND o.titulo LIKE :obra';
            $params['obra'] = '%' . trim((string) ($filtros['obra'] ?? '')) . '%';
        }

        return [$where, $params];
    }

    /**
     * Colunas da cor (CDD e classificação escolhida), iguais na lista e no PDF.
     *
     * @return array{0: string, 1: string} [colunas extras, junção]
     */
    private function colunasCor(string $maisFicha = ''): array
    {
        $extras = '';
        if ($this->model->temFicha()) {
            $extras .= ', o.cdd' . $maisFicha;
        }
        $juncao = '';
        if ($this->model->temClassificacao()) {
            $extras .= ', c.codigo AS classificacao_codigo, c.cor_nome AS classificacao_cor_nome, c.cor_hex AS classificacao_cor_hex';
            $juncao = ' LEFT JOIN biblioteca_classificacoes c ON c.id = o.classificacao_id';
        }

        return [$extras, $juncao];
    }

    /**
     * Completa a cor pelo CDD (fonte única da cor da etiqueta: lista e PDF).
     *
     * @param list<array<string, mixed>> $linhas
     * @return list<array<string, mixed>>
     */
    private function comCor(array $linhas, int $bibliotecaId): array
    {
        $classificacoes = $this->model->listarClassificacoes($bibliotecaId, true);

        return array_map(static fn (array $linha): array => BibliotecaEtiquetaFolha::completarCor($linha, $classificacoes), $linhas);
    }

    private function logoData(string $caminho): string
    {
        if ($caminho === '' || str_contains($caminho, '..')) {
            return '';
        }
        $config = require dirname(__DIR__, 4) . '/config/app.php';
        $config['media']['tenant_prefix'] = true;
        $storage = new \App\Infra\Services\MediaStorageService($config);
        $bin = $storage->getContents('biblioteca', $caminho);
        if ($bin === null || $bin === '') {
            return '';
        }
        $mime = 'image/png';
        if (str_ends_with(strtolower($caminho), '.jpg') || str_ends_with(strtolower($caminho), '.jpeg')) {
            $mime = 'image/jpeg';
        } elseif (str_ends_with(strtolower($caminho), '.webp')) {
            $mime = 'image/webp';
        } elseif (str_ends_with(strtolower($caminho), '.svg')) {
            $mime = 'image/svg+xml';
        }

        return 'data:' . $mime . ';base64,' . base64_encode($bin);
    }

    /**
     * @param array<string, mixed> $arquivo
     * @return array{ok: bool, erro?: string, caminho?: string}
     */
    private function guardarLogo(array $arquivo): array
    {
        if ((int) ($arquivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($arquivo['tmp_name'] ?? ''))) {
            return ['ok' => false, 'erro' => 'Arquivo de logo inválido.'];
        }
        if ((int) ($arquivo['size'] ?? 0) > 2 * 1024 * 1024) {
            return ['ok' => false, 'erro' => 'A logo deve ter no máximo 2 MB.'];
        }
        $tmp = (string) $arquivo['tmp_name'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) (finfo_file($finfo, $tmp) ?: '') : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/svg+xml' => 'svg'];
        if (!isset($exts[$mime])) {
            return ['ok' => false, 'erro' => 'A logo deve ser PNG, JPG, WebP ou SVG.'];
        }
        $config = require dirname(__DIR__, 4) . '/config/app.php';
        $config['media']['tenant_prefix'] = true;
        $storage = new \App\Infra\Services\MediaStorageService($config);
        $chave = 'etiquetas/' . bin2hex(random_bytes(16)) . '.' . $exts[$mime];
        if (!$storage->put('biblioteca', $chave, $tmp, $mime)) {
            return ['ok' => false, 'erro' => 'Não foi possível guardar a logo.'];
        }

        return ['ok' => true, 'caminho' => $chave];
    }

    private function nulo($valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : mb_substr($texto, 0, 80);
    }
}
