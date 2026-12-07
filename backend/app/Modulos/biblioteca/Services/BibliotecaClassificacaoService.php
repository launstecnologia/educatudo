<?php

namespace App\Modulos\Biblioteca\Services;

use App\Modulos\Biblioteca\Models\BibliotecaModel;

class BibliotecaClassificacaoService
{
    private BibliotecaModel $model;

    public function __construct(BibliotecaModel $model)
    {
        $this->model = $model;
    }

    /**
     * @param array<string, mixed> $user
     * @return array{ok: bool, erro?: string, biblioteca?: array<string, mixed>, itens?: list<array<string, mixed>>, usa_codigo?: bool}
     */
    public function painel(array $user): array
    {
        $biblioteca = $this->bibliotecaAtiva($user);
        if (!$biblioteca['ok']) {
            return $biblioteca;
        }
        $id = (int) $biblioteca['biblioteca']['id'];

        return [
            'ok' => true,
            'biblioteca' => $biblioteca['biblioteca'],
            'itens' => $this->model->listarClassificacoes($id, false),
            'usa_codigo' => BibliotecaClassificacaoLista::usaCodigo((string) $biblioteca['biblioteca']['esquema_classificacao']),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function opcoesParaObra(int $bibliotecaId, ?int $atualId): array
    {
        if ($bibliotecaId <= 0 || !$this->model->temClassificacao()) {
            return [];
        }

        return array_values(array_filter(
            $this->model->listarClassificacoes($bibliotecaId, false),
            static fn (array $item): bool => BibliotecaClassificacaoLista::visivelNoCadastro($item, $atualId)
        ));
    }

    /**
     * @return array{ok: bool, erro?: string, id: ?int}
     */
    public function aceitarNaObra(int $informada, int $bibliotecaId, ?int $atualId): array
    {
        if (!$this->model->temClassificacao() || $informada <= 0) {
            return ['ok' => true, 'id' => null];
        }
        $row = $this->model->obterClassificacao($informada);
        if ($row === null || (int) $row['biblioteca_id'] !== $bibliotecaId) {
            return ['ok' => false, 'erro' => 'Escolha uma classificação desta biblioteca.', 'id' => null];
        }
        if (!BibliotecaClassificacaoLista::visivelNoCadastro($row, $atualId)) {
            return ['ok' => false, 'erro' => 'Esta classificação está inativa.', 'id' => null];
        }

        return ['ok' => true, 'id' => $informada];
    }

    /**
     * @param array<string, mixed> $post
     * @param array<string, mixed> $user
     * @return array{ok: bool, erro?: string}
     */
    public function salvar(array $post, array $user, int $operadorId): array
    {
        $biblioteca = $this->bibliotecaAtiva($user);
        if (!$biblioteca['ok']) {
            return $biblioteca;
        }
        $bibliotecaId = (int) $biblioteca['biblioteca']['id'];
        $esquema = (string) $biblioteca['biblioteca']['esquema_classificacao'];
        $ids = $post['id'] ?? [];
        if (!is_array($ids)) {
            return ['ok' => false, 'erro' => 'Não foi possível ler a tabela.'];
        }
        $n = count($ids);
        $codigos = $this->coluna($post, 'codigo', $n);
        $descricoes = $this->coluna($post, 'descricao', $n);
        $nomes = $this->coluna($post, 'cor_nome', $n);
        $hexes = $this->coluna($post, 'cor_hex', $n);
        $ativos = $this->coluna($post, 'ativo', $n);
        $itens = [];
        for ($i = 0; $i < $n; $i++) {
            $id = (int) $ids[$i];
            $descricao = $descricoes[$i];
            $vazio = trim($descricao) === '' && trim($codigos[$i]) === '' && trim($nomes[$i]) === '' && trim($hexes[$i]) === '';
            if ($id <= 0 && $vazio) {
                continue;
            }
            $montado = BibliotecaClassificacaoLista::montar($esquema, $codigos[$i], $descricao, $nomes[$i], $hexes[$i]);
            if (!$montado['ok'] || $montado['item'] === null) {
                return ['ok' => false, 'erro' => (string) ($montado['erro'] ?? 'Linha inválida.')];
            }
            $itens[] = $montado['item'] + [
                'id' => $id,
                'ativo' => (int) $ativos[$i] === 0 ? 0 : 1,
            ];
        }
        if ($itens === []) {
            return ['ok' => false, 'erro' => 'Inclua ao menos uma classificação.'];
        }

        return $this->gravar($bibliotecaId, $operadorId, function () use ($bibliotecaId, $itens): void {
            foreach ($itens as $item) {
                $id = (int) $item['id'];
                unset($item['id']);
                if ($id > 0) {
                    $atual = $this->model->obterClassificacao($id);
                    if ($atual === null || (int) $atual['biblioteca_id'] !== $bibliotecaId) {
                        throw new BibliotecaOperacaoException('Classificação de outra biblioteca.');
                    }
                    $this->model->atualizarClassificacao($id, $item);
                    continue;
                }
                $item['biblioteca_id'] = $bibliotecaId;
                $item['ordem'] = $this->model->proximaOrdemClassificacao($bibliotecaId);
                $this->model->inserirClassificacao($item);
            }
        }, 'salvar');
    }

    /**
     * @param array<string, mixed> $user
     * @return array{ok: bool, erro?: string}
     */
    public function importar(string $texto, array $user, int $operadorId): array
    {
        $biblioteca = $this->bibliotecaAtiva($user);
        if (!$biblioteca['ok']) {
            return $biblioteca;
        }
        if (mb_strlen($texto) > 20000) {
            return ['ok' => false, 'erro' => 'A lista passou de 20 mil caracteres. Divida em partes.'];
        }
        $bibliotecaId = (int) $biblioteca['biblioteca']['id'];
        $lido = BibliotecaClassificacaoLista::interpretar($texto, (string) $biblioteca['biblioteca']['esquema_classificacao']);
        if ($lido['erros'] !== []) {
            return ['ok' => false, 'erro' => $this->resumoErros($lido['erros'])];
        }
        if ($lido['itens'] === []) {
            return ['ok' => false, 'erro' => 'Cole ao menos uma linha.'];
        }

        return $this->gravar($bibliotecaId, $operadorId, function () use ($bibliotecaId, $lido): void {
            foreach ($lido['itens'] as $item) {
                $item['biblioteca_id'] = $bibliotecaId;
                $item['ordem'] = $this->model->proximaOrdemClassificacao($bibliotecaId);
                $item['ativo'] = 1;
                $this->model->inserirClassificacao($item);
            }
        }, 'importar');
    }

    /**
     * @param array<string, mixed> $user
     * @return array{ok: bool, erro?: string}
     */
    public function mover(string $direcao, int $id, array $user, int $operadorId): array
    {
        $biblioteca = $this->bibliotecaAtiva($user);
        if (!$biblioteca['ok']) {
            return $biblioteca;
        }
        if (!in_array($direcao, ['subir', 'descer'], true) || $id <= 0) {
            return ['ok' => false, 'erro' => 'Não foi possível reordenar.'];
        }
        $bibliotecaId = (int) $biblioteca['biblioteca']['id'];
        $lista = $this->model->listarClassificacoes($bibliotecaId, false);
        $posicao = null;
        foreach ($lista as $indice => $item) {
            if ((int) $item['id'] === $id) {
                $posicao = $indice;
                break;
            }
        }
        if ($posicao === null) {
            return ['ok' => false, 'erro' => 'Classificação de outra biblioteca.'];
        }
        $destino = $direcao === 'subir' ? $posicao - 1 : $posicao + 1;
        if ($destino < 0 || $destino >= count($lista)) {
            return ['ok' => true];
        }
        $trocada = $lista;
        [$trocada[$posicao], $trocada[$destino]] = [$trocada[$destino], $trocada[$posicao]];
        $ids = array_map(static fn (array $item): int => (int) $item['id'], $trocada);

        return $this->gravar($bibliotecaId, $operadorId, function () use ($bibliotecaId, $ids): void {
            $this->model->ordenarClassificacoes($bibliotecaId, $ids);
        }, 'ordenar');
    }

    /**
     * @param array<string, mixed> $user
     * @return array{ok: bool, erro?: string, biblioteca?: array<string, mixed>}
     */
    private function bibliotecaAtiva(array $user): array
    {
        if (!$this->model->temClassificacao()) {
            return ['ok' => false, 'erro' => 'Atualize o banco da escola para usar a classificação.'];
        }
        $id = (int) (BibliotecaContexto::id() ?? 0);
        if ($id <= 0) {
            return ['ok' => false, 'erro' => 'Selecione a biblioteca.'];
        }
        if (!(new BibliotecaEscopoService($this->model))->podeOperar($user, $id)) {
            return ['ok' => false, 'erro' => 'Biblioteca indisponível.'];
        }
        $biblioteca = $this->model->obterBiblioteca($id);
        if ($biblioteca === null) {
            return ['ok' => false, 'erro' => 'Biblioteca não encontrada.'];
        }

        return ['ok' => true, 'biblioteca' => $biblioteca];
    }

    /**
     * @param array<string, mixed> $post
     * @return list<string>
     */
    private function coluna(array $post, string $chave, int $n): array
    {
        $valor = $post[$chave] ?? [];
        $saida = [];
        for ($i = 0; $i < $n; $i++) {
            $saida[] = is_array($valor) ? (string) ($valor[$i] ?? '') : '';
        }

        return $saida;
    }

    /**
     * @param list<string> $erros
     */
    private function resumoErros(array $erros): string
    {
        $mostrar = array_slice($erros, 0, 8);
        $texto = implode(' ', $mostrar);
        $resto = count($erros) - count($mostrar);
        if ($resto > 0) {
            $texto .= ' E mais ' . $resto . ' linha(s).';
        }

        return $texto;
    }

    /**
     * @return array{ok: bool, erro?: string}
     */
    private function gravar(int $bibliotecaId, int $operadorId, callable $acao, string $nome): array
    {
        $db = $this->model->db();
        $db->beginTransaction();
        try {
            $acao();
            if ($db->inTransaction()) {
                $db->commit();
            }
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
        $this->model->auditar('classificacao', $bibliotecaId, $nome, $operadorId > 0 ? $operadorId : null, null, ['biblioteca_id' => $bibliotecaId]);

        return ['ok' => true];
    }
}
