<?php

namespace App\Modulos\Biblioteca\Services;

use App\Modulos\Biblioteca\Models\BibliotecaModel;

class BibliotecaCatalogoService
{
    private BibliotecaModel $model;
    private BibliotecaCapaOnline $capaOnline;

    public function __construct(?BibliotecaModel $model = null, ?BibliotecaCapaOnline $capaOnline = null)
    {
        $this->model = $model ?? new BibliotecaModel();
        $this->capaOnline = $capaOnline ?? new BibliotecaCapaOnline();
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
        if (!$this->model->temClassificacao() && $categoriaNova !== '') {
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
        if ($antes !== null && !$this->naBibliotecaAtiva($antes)) {
            return ['ok' => false, 'erro' => 'Esta obra pertence a outra biblioteca.'];
        }
        $classificacaoId = null;
        if ($this->model->temClassificacao()) {
            $bibliotecaDaObra = (int) (BibliotecaContexto::id() ?? 0);
            if (is_array($antes) && (int) ($antes['biblioteca_id'] ?? 0) > 0) {
                $bibliotecaDaObra = (int) $antes['biblioteca_id'];
            }
            $atual = is_array($antes) ? (int) ($antes['classificacao_id'] ?? 0) : 0;
            $classificacao = (new BibliotecaClassificacaoService($this->model))->aceitarNaObra(
                (int) ($post['classificacao_id'] ?? 0),
                $bibliotecaDaObra,
                $atual > 0 ? $atual : null
            );
            if (!$classificacao['ok']) {
                return ['ok' => false, 'erro' => (string) ($classificacao['erro'] ?? 'Classificação inválida.')];
            }
            $classificacaoId = $classificacao['id'];
            $categoriaId = is_array($antes) ? (int) ($antes['categoria_id'] ?? 0) : 0;
        }
        $capaPath = $antes['capa'] ?? null;
        $fonteOnline = (string) ($post['capa_online'] ?? '');
        switch (BibliotecaCapaOnline::decidir($capa, $fonteOnline, !empty($post['remover_capa']))) {
            case 'upload':
                $enviada = $this->guardarCapa($capa);
                if (!$enviada['ok']) {
                    return $enviada;
                }
                $capaPath = $enviada['caminho'];
                break;
            case 'online':
                $baixada = $this->capaOnline->baixar($fonteOnline, $isbn['isbn']);
                if (!$baixada['ok']) {
                    return $baixada;
                }
                $enviada = $this->armazenarCapa($baixada['arquivo'], $baixada['mime']);
                @unlink($baixada['arquivo']);
                if (!$enviada['ok']) {
                    return $enviada;
                }
                $capaPath = $enviada['caminho'];
                break;
            case 'remover':
                $capaPath = null;
                break;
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
        if ($this->model->temClassificacao()) {
            $dados['classificacao_id'] = $classificacaoId;
        }
        if ($this->model->temFicha()) {
            $ficha = BibliotecaFichaCampos::normalizar($post);
            if (!$ficha['ok']) {
                return ['ok' => false, 'erro' => (string) ($ficha['erro'] ?? 'Revise CDD, CDU ou Cutter.')];
            }
            $dados += $ficha['campos'];
        }

        if ($id) {
            $this->model->atualizarObra($id, $dados);
        } else {
            $bibliotecaId = BibliotecaContexto::id();
            if ($this->model->temEscopo() && ($bibliotecaId === null || $bibliotecaId <= 0)) {
                return ['ok' => false, 'erro' => 'Selecione a biblioteca antes de cadastrar a obra.'];
            }
            $dados['criado_por'] = $operadorId;
            if ($bibliotecaId !== null && $bibliotecaId > 0) {
                $dados['biblioteca_id'] = $bibliotecaId;
            }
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
        if (!$this->naBibliotecaAtiva($obra)) {
            return ['ok' => false, 'erro' => 'Esta obra pertence a outra biblioteca.'];
        }
        if ($this->model->obraTemEmprestimoAtivo($id)) {
            return ['ok' => false, 'erro' => 'Há exemplar emprestado. Resolva a circulação antes de desativar a obra.'];
        }
        $this->model->desativarObra($id);
        $this->model->auditar('obra', $id, 'desativar', $operadorId, ['ativo' => 1], ['ativo' => 0]);

        return ['ok' => true];
    }

    public function sugestaoTombo(): string
    {
        if (!$this->model->temEscopo()) {
            return '';
        }
        $bibliotecaId = (int) (BibliotecaContexto::id() ?? 0);
        if ($bibliotecaId <= 0) {
            return '';
        }
        $biblioteca = $this->model->obterBiblioteca($bibliotecaId);
        if ($biblioteca === null) {
            return '';
        }

        return BibliotecaTombo::montar((string) ($biblioteca['tombo_prefixo'] ?? ''), (int) ($biblioteca['tombo_proximo'] ?? 1));
    }

    public function salvarExemplar(array $post, ?int $id, int $operadorId): array
    {
        $preparado = $this->prepararExemplar($post, $id);
        if (empty($preparado['ok'])) {
            return $preparado;
        }

        return $this->transacao(function () use ($preparado, $id, $operadorId, $post) {
            $obra = $preparado['obra'];
            $antes = $preparado['antes'];
            $bibliotecaId = (int) ($obra['biblioteca_id'] ?? 0);
            $tombo = strtoupper(trim((string) ($post['tombo'] ?? '')));
            if ($id === null && $this->model->temEscopo() && $bibliotecaId > 0) {
                $this->model->travarObra((int) $obra['id']);
                $alocado = $this->alocarTombo($bibliotecaId, $tombo, (string) ($post['tombo_sugerido'] ?? ''));
                if (empty($alocado['ok'])) {
                    throw new BibliotecaOperacaoException((string) $alocado['erro']);
                }
                $tombo = (string) $alocado['tombo'];
            } elseif ($tombo === '') {
                throw new BibliotecaOperacaoException('Informe o tombo.');
            } elseif ($this->model->tomboExiste($tombo, (int) $id, $bibliotecaId > 0 ? $bibliotecaId : null)) {
                throw new BibliotecaOperacaoException('Já existe um exemplar com este tombo nesta biblioteca.');
            }
            $barras = trim((string) ($post['codigo_barras'] ?? ''));
            if ($barras === '' && $id === null) {
                $barras = $tombo;
            }
            if ($barras !== '' && $this->model->codigoBarrasExiste($barras, (int) $id, $bibliotecaId > 0 ? $bibliotecaId : null)) {
                throw new BibliotecaOperacaoException('Já existe um exemplar com este código de barras nesta biblioteca.');
            }
            $dados = $preparado['dados'];
            $dados['tombo'] = $tombo;
            $dados['codigo_barras'] = $barras !== '' ? $barras : null;
            if ($id === null) {
                $dados['numero_exemplar'] = BibliotecaTombo::proximoNumero($this->model->maiorNumeroExemplar((int) $obra['id']));
                if ($bibliotecaId > 0) {
                    $dados['biblioteca_id'] = $bibliotecaId;
                }
                $id = $this->model->inserirExemplar($dados);
            } else {
                $this->model->atualizarExemplar((int) $id, $dados);
                if ($this->model->temEscopo() && $bibliotecaId > 0) {
                    $this->avancarSequenciaSeMaior($bibliotecaId, $tombo);
                }
            }
            $this->model->auditar('exemplar', (int) $id, $antes ? 'atualizar' : 'criar', $operadorId, $antes ? ['tombo' => $antes['tombo'], 'status' => $antes['status']] : null, $dados);

            return ['ok' => true, 'id' => (int) $id, 'ids' => [(int) $id]];
        });
    }

    public function salvarExemplaresLote(int $obraId, array $post, int $operadorId): array
    {
        $quantidade = (int) ($post['quantidade'] ?? 0);
        if ($quantidade < 1 || $quantidade > 30) {
            return ['ok' => false, 'erro' => 'Informe de 1 a 30 exemplares.'];
        }
        $post['obra_id'] = $obraId;
        $preparado = $this->prepararExemplar($post, null);
        if (empty($preparado['ok'])) {
            return $preparado;
        }

        return $this->transacao(function () use ($preparado, $quantidade, $operadorId) {
            $obra = $preparado['obra'];
            $bibliotecaId = (int) ($obra['biblioteca_id'] ?? 0);
            if (!$this->model->temEscopo() || $bibliotecaId <= 0) {
                throw new BibliotecaOperacaoException('O lote usa o tombo automático da biblioteca. Atualize o banco antes.');
            }
            $this->model->travarObra((int) $obra['id']);
            $numero = $this->model->maiorNumeroExemplar((int) $obra['id']);
            $ids = [];
            for ($i = 0; $i < $quantidade; $i++) {
                $alocado = $this->alocarTombo($bibliotecaId, '', '');
                if (empty($alocado['ok'])) {
                    throw new BibliotecaOperacaoException((string) $alocado['erro']);
                }
                $numero = BibliotecaTombo::proximoNumero($numero);
                $dados = $preparado['dados'];
                $dados['tombo'] = (string) $alocado['tombo'];
                $dados['codigo_barras'] = (string) $alocado['tombo'];
                $dados['numero_exemplar'] = $numero;
                $dados['biblioteca_id'] = $bibliotecaId;
                $dados['status'] = 'disponivel';
                $ids[] = $this->model->inserirExemplar($dados);
            }
            $this->model->auditar('obra', (int) $obra['id'], 'exemplares_lote', $operadorId, null, [
                'quantidade' => $quantidade,
                'ids' => $ids,
            ]);

            return ['ok' => true, 'id' => (int) $obra['id'], 'ids' => $ids];
        });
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
            if (!$this->naBibliotecaAtiva($exemplar)) {
                throw new BibliotecaOperacaoException('Este exemplar pertence a outra biblioteca.');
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
        return $this->armazenarCapa($tmp, $mime);
    }

    /** Guarda a imagem da capa (enviada ou baixada da internet) no armazenamento da Biblioteca. */
    private function armazenarCapa(string $tmp, string $mime): array
    {
        $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($exts[$mime])) {
            return ['ok' => false, 'erro' => 'A capa deve ser JPG, PNG ou WebP.'];
        }
        $config = require dirname(__DIR__, 4) . '/config/app.php';
        $config['media']['tenant_prefix'] = true;
        $storage = new \App\Infra\Services\MediaStorageService($config);
        $chave = 'capas/' . bin2hex(random_bytes(16)) . '.' . $exts[$mime];
        if (!$storage->put('biblioteca', $chave, $tmp, $mime)) {
            error_log('Biblioteca: falha ao armazenar capa. ' . $storage->getLastError());
            return ['ok' => false, 'erro' => 'Não foi possível guardar a capa.'];
        }

        return ['ok' => true, 'caminho' => $chave];
    }

    private function naBibliotecaAtiva(array $row): bool
    {
        $id = (int) ($row['biblioteca_id'] ?? 0);

        return BibliotecaContexto::aceita($id > 0 ? $id : null);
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
            if (str_contains($e->getMessage(), '1062')) {
                return ['ok' => false, 'erro' => 'Tombo ou código de barras já cadastrado.'];
            }
            throw $e;
        }
    }

    /**
     * @return array{ok: bool, erro?: string, obra?: array, antes?: ?array, dados?: array}
     */
    private function prepararExemplar(array $post, ?int $id): array
    {
        $obraId = (int) ($post['obra_id'] ?? 0);
        $obra = $this->model->obterObra($obraId);
        if ($obra === null || (int) $obra['ativo'] !== 1) {
            return ['ok' => false, 'erro' => 'Escolha uma obra ativa.'];
        }
        if (!$this->naBibliotecaAtiva($obra)) {
            return ['ok' => false, 'erro' => 'Esta obra pertence a outra biblioteca.'];
        }
        $condicao = (string) ($post['condicao'] ?? 'bom');
        if (!in_array($condicao, ['novo', 'bom', 'regular', 'danificado'], true)) {
            $condicao = 'bom';
        }
        $status = (string) ($post['status'] ?? 'disponivel');
        $antes = $id ? $this->model->obterExemplar($id) : null;
        if ($id && $antes === null) {
            return ['ok' => false, 'erro' => 'Exemplar não encontrado.'];
        }
        if ($antes !== null && !$this->naBibliotecaAtiva($antes)) {
            return ['ok' => false, 'erro' => 'Este exemplar pertence a outra biblioteca.'];
        }
        if ($antes !== null) {
            $erro = BibliotecaRegras::podeAlterarStatusManual((string) $antes['status'], $status);
            if ($erro !== null) {
                return ['ok' => false, 'erro' => $erro];
            }
        } else {
            $status = $status === 'danificado' || $status === 'perdido' ? $status : 'disponivel';
        }

        return [
            'ok' => true,
            'obra' => $obra,
            'antes' => $antes,
            'dados' => [
                'obra_id' => $obraId,
                'localizacao' => $this->nulo($post['localizacao'] ?? ($obra['localizacao_padrao'] ?? '')),
                'data_entrada' => $this->data($post['data_entrada'] ?? ''),
                'origem' => $this->nulo($post['origem'] ?? ''),
                'condicao' => $condicao,
                'status' => $status,
                'observacoes' => $this->nulo($post['observacoes'] ?? ''),
            ],
        ];
    }

    /**
     * @return array{ok: bool, tombo?: string, proximo?: int, erro?: string}
     */
    private function alocarTombo(int $bibliotecaId, string $pedido, string $sugerido): array
    {
        $biblioteca = $this->model->travarBiblioteca($bibliotecaId);
        if ($biblioteca === null) {
            return ['ok' => false, 'erro' => 'Biblioteca não encontrada.'];
        }
        $prefixo = (string) ($biblioteca['tombo_prefixo'] ?? '');
        $cursor = (int) ($biblioteca['tombo_proximo'] ?? 1);
        $reserva = BibliotecaTombo::reservar(
            $pedido,
            $sugerido,
            $prefixo,
            $cursor,
            fn (string $tombo): bool => $this->model->tomboExiste($tombo, 0, $bibliotecaId)
        );
        if (empty($reserva['ok'])) {
            return $reserva;
        }
        $this->model->definirProximoTombo($bibliotecaId, (int) $reserva['proximo']);

        return $reserva;
    }

    private function avancarSequenciaSeMaior(int $bibliotecaId, string $tombo): void
    {
        $biblioteca = $this->model->travarBiblioteca($bibliotecaId);
        if ($biblioteca === null) {
            return;
        }
        $proximo = BibliotecaTombo::avancar(
            (int) ($biblioteca['tombo_proximo'] ?? 1),
            BibliotecaTombo::numeroDe($tombo, (string) ($biblioteca['tombo_prefixo'] ?? ''))
        );
        if ($proximo !== (int) ($biblioteca['tombo_proximo'] ?? 1)) {
            $this->model->definirProximoTombo($bibliotecaId, $proximo);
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
