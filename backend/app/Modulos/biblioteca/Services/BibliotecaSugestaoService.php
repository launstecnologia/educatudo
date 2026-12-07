<?php

namespace App\Modulos\Biblioteca\Services;

use App\Modulos\Biblioteca\Models\BibliotecaModel;

class BibliotecaSugestaoService
{
    private BibliotecaModel $model;

    public function __construct(BibliotecaModel $model)
    {
        $this->model = $model;
    }

    /**
     * @param array<string, mixed> $post
     * @return array<string, mixed>
     */
    public function montar(array $post): array
    {
        if (!$this->model->temFicha()) {
            return ['erro' => 'Atualize o banco da escola para usar CDD e Cutter.'];
        }
        $titulo = trim((string) ($post['titulo'] ?? ''));
        $autorAtual = trim((string) ($post['autor_entrada'] ?? ''));
        $autorNovo = $autorAtual === ''
            ? BibliotecaAutorEntrada::primeiroAutor((string) ($post['autores'] ?? ''))
            : '';
        $autorCalculo = $autorAtual !== '' ? $autorAtual : $autorNovo;

        $cddAtual = trim((string) ($post['cdd'] ?? ''));
        $cddNovo = '';
        $origem = null;
        if ($cddAtual === '') {
            $cddNovo = (string) ((new IdentificacaoLivro())->deweyPorIsbn((string) ($post['isbn'] ?? '')) ?? '');
            if ($cddNovo !== '') {
                $origem = 'catalogo';
            }
        }
        $cdd = $cddAtual !== '' ? $cddAtual : $cddNovo;

        $cutterAtual = trim((string) ($post['cutter'] ?? ''));
        $cutterNovo = $cutterAtual === ''
            ? (string) (BibliotecaCutter::calcular($autorCalculo, $titulo, $this->model->tabelaCutter()) ?? '')
            : '';

        $classificacaoAtual = (int) ($post['classificacao_id'] ?? 0);
        $classificacaoNova = null;
        if ($classificacaoAtual <= 0 && $cdd !== '' && $this->model->temClassificacao()) {
            $bibliotecaId = (int) (BibliotecaContexto::id() ?? 0);
            $classificacaoNova = BibliotecaCddLocal::sugerirId(
                $cdd,
                $this->model->listarClassificacoes($bibliotecaId, false)
            );
        }

        $resposta = [
            'origem_rotulo' => BibliotecaFichaCampos::rotulo($origem),
            'aviso' => '',
        ];
        if ($autorNovo !== '') {
            $resposta['autor_entrada'] = $autorNovo;
        }
        if ($cddNovo !== '') {
            $resposta['cdd'] = $cddNovo;
        }
        if ($cutterNovo !== '') {
            $resposta['cutter'] = $cutterNovo;
        }
        if ($classificacaoNova !== null) {
            $resposta['classificacao_id'] = $classificacaoNova;
        }
        if ($origem !== null) {
            $resposta['origem_classificacao'] = $origem;
        }
        $sugeriu = isset($resposta['autor_entrada']) || isset($resposta['cdd']) || isset($resposta['cutter']) || isset($resposta['classificacao_id']);
        if (!$sugeriu) {
            $resposta['aviso'] = 'Nada novo para sugerir. Os campos já preenchidos foram mantidos.';
        } elseif ($classificacaoAtual <= 0 && $classificacaoNova === null && $cdd !== '') {
            $resposta['aviso'] = 'Não há classificação local para este CDD. Escolha na lista.';
        }

        return $resposta;
    }
}
