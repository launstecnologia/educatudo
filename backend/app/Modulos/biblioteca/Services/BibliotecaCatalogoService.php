<?php

namespace App\Modulos\Biblioteca\Services;

use App\Modulos\Biblioteca\Models\BibliotecaModel;

class BibliotecaCatalogoService
{
    private BibliotecaModel $model;

    public function __construct(?BibliotecaModel $model = null)
    {
        $this->model = $model ?? new BibliotecaModel();
    }

    public function model(): BibliotecaModel
    {
        return $this->model;
    }

    public function salvarObra(array $post, ?array $capa, ?int $id, int $operadorId): array
    {
        $titulo = trim((string) ($post['titulo'] ?? ''));
        if ($titulo === '') {
            return ['ok' => false, 'erro' => 'Informe o título.'];
        }
        $isbn = BibliotecaRegras::normalizarIsbn((string) ($post['isbn'] ?? ''));
        if (!$isbn['ok']) {
            return ['ok' => false, 'erro' => $isbn['erro']];
        }
        $ano = trim((string) ($post['ano_publicacao'] ?? ''));
        $anoValor = null;
        if ($ano !== '') {
            $anoValor = (int) $ano;
            if ($anoValor < 1000 || $anoValor > 2100) {
                return ['ok' => false, 'erro' => 'Ano de publicação inválido.'];
            }
        }
        $paginas = trim((string) ($post['paginas'] ?? ''));
        $paginasValor = $paginas === '' ? null : max(0, (int) $paginas);

        $categoriaId = (int) ($post['categoria_id'] ?? 0);
        $categoriaNova = trim((string) ($post['categoria_nome'] ?? ''));
        if ($categoriaNova !== '') {
            $categoriaId = $this->model->acharOuCriarCategoria($categoriaNova);
        }
        $editoraId = (int) ($post['editora_id'] ?? 0);
        $editoraNova = trim((string) ($post['editora_nome'] ?? ''));
        if ($editoraNova !== '') {
            $editoraId = $this->model->acharOuCriarEditora($editoraNova);
        }

        $antes = $id ? $this->model->obterObra($id) : null;
        if ($id && $antes === null) {
            return ['ok' => false, 'erro' => 'Obra não encontrada.'];
        }
        $capaPath = $antes['capa'] ?? null;
        if ($capa !== null && (int) ($capa['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $enviada = $this->guardarCapa($capa);
            if (!$enviada['ok']) {
                return $enviada;
            }
            $capaPath = $enviada['caminho'];
        }

        $dados = [
            'titulo' => $titulo,
            'subtitulo' => $this->nulo($post['subtitulo'] ?? ''),
            'isbn' => $isbn['isbn'] !== '' ? $isbn['isbn'] : null,
            'edicao' => $this->nulo($post['edicao'] ?? ''),
            'ano_publicacao' => $anoValor,
            'idioma' => trim((string) ($post['idioma'] ?? '')) ?: 'pt-BR',
            'descricao' => $this->nulo($post['descricao'] ?? ''),
            'categoria_id' => $categoriaId > 0 ? $categoriaId : null,
            'editora_id' => $editoraId > 0 ? $editoraId : null,
            'colecao' => $this->nulo($post['colecao'] ?? ''),
            'volume' => $this->nulo($post['volume'] ?? ''),
            'paginas' => $paginasValor,
            'capa' => $capaPath,
            'localizacao_padrao' => $this->nulo($post['localizacao_padrao'] ?? ''),
            'observacoes' => $this->nulo($post['observacoes'] ?? ''),
        ];

        if ($id) {
            $this->model->atualizarObra($id, $dados);
        } else {
            $dados['criado_por'] = $operadorId;
            $id = $this->model->inserirObra($dados);
        }
        $this->model->sincronizarAutores($id, $this->idsAutores((string) ($post['autores'] ?? '')));
        $this->model->auditar('obra', $id, $antes ? 'atualizar' : 'criar', $operadorId, $antes ? ['titulo' => $antes['titulo']] : null, ['titulo' => $titulo]);

        return ['ok' => true, 'id' => $id];
    }

    public function desativarObra(int $id, int $operadorId): array
    {
        $obra = $this->model->obterObra($id);
        if ($obra === null) {
            return ['ok' => false, 'erro' => 'Obra não encontrada.'];
        }
        if ($this->model->obraTemEmprestimoAtivo($id)) {
            return ['ok' => false, 'erro' => 'Há exemplar emprestado. Resolva a circulação antes de desativar a obra.'];
        }
        $this->model->desativarObra($id);
        $this->model->auditar('obra', $id, 'desativar', $operadorId, ['ativo' => 1], ['ativo' => 0]);

        return ['ok' => true];
    }

    public function salvarExemplar(array $post, ?int $id, int $operadorId): array
    {
        $obraId = (int) ($post['obra_id'] ?? 0);
        $obra = $this->model->obterObra($obraId);
        if ($obra === null || (int) $obra['ativo'] !== 1) {
            return ['ok' => false, 'erro' => 'Escolha uma obra ativa.'];
        }
        $tombo = strtoupper(trim((string) ($post['tombo'] ?? '')));
        if ($tombo === '') {
            return ['ok' => false, 'erro' => 'Informe o tombo.'];
        }
        if ($this->model->tomboExiste($tombo, (int) $id)) {
            return ['ok' => false, 'erro' => 'Já existe um exemplar com este tombo.'];
        }
        $barras = trim((string) ($post['codigo_barras'] ?? ''));
        $condicao = (string) ($post['condicao'] ?? 'bom');
        if (!in_array($condicao, ['novo', 'bom', 'regular', 'danificado'], true)) {
            $condicao = 'bom';
        }
        $status = (string) ($post['status'] ?? 'disponivel');
        $antes = $id ? $this->model->obterExemplar($id) : null;
        if ($id && $antes === null) {
            return ['ok' => false, 'erro' => 'Exemplar não encontrado.'];
        }
        if ($antes !== null) {
            $erro = BibliotecaRegras::podeAlterarStatusManual((string) $antes['status'], $status);
            if ($erro !== null) {
                return ['ok' => false, 'erro' => $erro];
            }
            $status = $status;
        } else {
            $status = $status === 'danificado' || $status === 'perdido' ? $status : 'disponivel';
        }
        $dados = [
            'obra_id' => $obraId,
            'tombo' => $tombo,
            'codigo_barras' => $barras !== '' ? $barras : null,
            'localizacao' => $this->nulo($post['localizacao'] ?? ($obra['localizacao_padrao'] ?? '')),
            'data_entrada' => $this->data($post['data_entrada'] ?? ''),
            'origem' => $this->nulo($post['origem'] ?? ''),
            'condicao' => $condicao,
            'status' => $status,
            'observacoes' => $this->nulo($post['observacoes'] ?? ''),
        ];
        try {
            if ($id) {
                $this->model->atualizarExemplar($id, $dados);
            } else {
                $id = $this->model->inserirExemplar($dados);
            }
        } catch (\Throwable $e) {
            if (str_contains($e->getMessage(), '1062')) {
                return ['ok' => false, 'erro' => 'Tombo ou código de barras já cadastrado.'];
            }
            throw $e;
        }
        $this->model->auditar('exemplar', $id, $antes ? 'atualizar' : 'criar', $operadorId, $antes ? ['tombo' => $antes['tombo'], 'status' => $antes['status']] : null, $dados);

        return ['ok' => true, 'id' => $id];
    }

    public function baixarExemplar(int $id, string $motivo, int $operadorId): array
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 5) {
            return ['ok' => false, 'erro' => 'Informe o motivo da baixa.'];
        }

        return $this->transacao(function () use ($id, $motivo, $operadorId) {
            $exemplar = $this->model->obterExemplar($id, true);
            if ($exemplar === null) {
                throw new BibliotecaOperacaoException('Exemplar não encontrado.');
            }
            if (in_array($exemplar['status'], ['emprestado', 'reservado'], true) || $this->model->emprestimoAtivoDoExemplar($id, true) !== null) {
                throw new BibliotecaOperacaoException('Resolva o empréstimo ou a reserva antes da baixa.');
            }
            if ($exemplar['status'] === 'baixado') {
                throw new BibliotecaOperacaoException('Este exemplar já foi baixado.');
            }
            $this->model->baixarExemplar($id, $motivo, $operadorId);
            $this->model->auditar('exemplar', $id, 'baixar', $operadorId, ['status' => $exemplar['status']], ['status' => 'baixado', 'motivo' => $motivo]);

            return ['ok' => true];
        });
    }

    public function vincularLeitor(string $tipo, int $referenciaId, int $operadorId): array
    {
        if (!in_array($tipo, ['aluno', 'professor', 'usuario'], true)) {
            return ['ok' => false, 'erro' => 'Tipo de leitor inválido.'];
        }
        if (!$this->model->pessoaExiste($tipo, $referenciaId)) {
            return ['ok' => false, 'erro' => 'Cadastro não encontrado ou inativo.'];
        }
        $leitor = $this->model->garantirLeitor($tipo, $referenciaId);
        $this->model->auditar('leitor', (int) $leitor['id'], 'vincular', $operadorId, null, [
            'tipo_referencia' => $tipo,
            'referencia_id' => $referenciaId,
        ]);

        return ['ok' => true, 'id' => (int) $leitor['id']];
    }

    public function garantirLeitorPortal(string $tipo, int $referenciaId): ?array
    {
        if (!$this->model->pessoaExiste($tipo, $referenciaId)) {
            return null;
        }
        $existente = $this->model->obterLeitorPorReferencia($tipo, $referenciaId);
        if ($existente !== null) {
            return $existente;
        }

        return $this->model->garantirLeitor($tipo, $referenciaId);
    }

    private function idsAutores(string $texto): array
    {
        $ids = [];
        $partes = preg_split('/[\r\n,;]+/', $texto) ?: [];
        foreach ($partes as $nome) {
            $nome = trim($nome);
            if ($nome === '') {
                continue;
            }
            $ids[] = $this->model->acharOuCriarAutor($nome);
        }

        return array_values(array_unique($ids));
    }

    private function guardarCapa(array $arquivo): array
    {
        if ((int) ($arquivo['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'erro' => 'Falha no envio da capa.'];
        }
        if (!is_uploaded_file((string) ($arquivo['tmp_name'] ?? ''))) {
            return ['ok' => false, 'erro' => 'Arquivo de capa inválido.'];
        }
        if ((int) ($arquivo['size'] ?? 0) > 2 * 1024 * 1024) {
            return ['ok' => false, 'erro' => 'A capa deve ter no máximo 2 MB.'];
        }
        $tmp = (string) $arquivo['tmp_name'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? (string) (finfo_file($finfo, $tmp) ?: '') : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($exts[$mime])) {
            return ['ok' => false, 'erro' => 'A capa deve ser JPG, PNG ou WebP.'];
        }
        $slug = defined('TENANT_SLUG') ? (string) TENANT_SLUG : 'escola';
        $slug = preg_replace('/[^a-z0-9_-]/i', '', $slug) ?: 'escola';
        $dir = dirname(__DIR__, 4) . '/public/uploads/' . $slug . '/biblioteca';
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            return ['ok' => false, 'erro' => 'Não foi possível guardar a capa.'];
        }
        $nome = 'capa_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $exts[$mime];
        if (!move_uploaded_file($tmp, $dir . '/' . $nome)) {
            return ['ok' => false, 'erro' => 'Não foi possível guardar a capa.'];
        }

        return ['ok' => true, 'caminho' => '/uploads/' . $slug . '/biblioteca/' . $nome];
    }

    private function transacao(callable $fn): array
    {
        $db = $this->model->db();
        $db->beginTransaction();
        try {
            $resultado = $fn();
            if ($db->inTransaction()) {
                $db->commit();
            }

            return $resultado;
        } catch (BibliotecaOperacaoException $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }

            return ['ok' => false, 'erro' => $e->getMessage()];
        } catch (\Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollback();
            }
            throw $e;
        }
    }

    private function nulo($valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    private function data($valor): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto)) {
            return null;
        }

        return $texto;
    }
}
