<?php

namespace App\Modulos\Biblioteca\Services;

use App\Modulos\Biblioteca\Models\BibliotecaModel;

/**
 * Quem vê qual biblioteca. Direção vê todas; a equipe vê as que opera.
 * Com uma biblioteca só, o seletor fica oculto.
 */
class BibliotecaEscopoService
{
    private BibliotecaModel $model;

    public function __construct(?BibliotecaModel $model = null)
    {
        $this->model = $model ?? new BibliotecaModel();
    }

    public function ligarAdmin(array $user): void
    {
        BibliotecaContexto::limpar();
        if (!$this->model->temEscopo()) {
            return;
        }
        $lista = $this->bibliotecasDoAdmin($user, true);
        $this->ligarLista($lista, 'biblioteca_ativa_id');
    }

    public function ligarPortal(string $tipo, int $referenciaId): void
    {
        BibliotecaContexto::limpar();
        if (!$this->model->temEscopo()) {
            return;
        }
        $lista = $tipo === 'professor'
            ? $this->bibliotecasDoProfessor($referenciaId)
            : $this->bibliotecasDoAluno($referenciaId);
        $this->ligarLista($lista, 'biblioteca_ativa_id');
    }

    public function trocar(int $bibliotecaId, array $permitidas): bool
    {
        foreach ($permitidas as $biblioteca) {
            if ((int) ($biblioteca['id'] ?? 0) === $bibliotecaId && (int) ($biblioteca['ativo'] ?? 1) === 1) {
                $_SESSION['biblioteca_ativa_id'] = $bibliotecaId;
                BibliotecaContexto::ligar($bibliotecaId, count($permitidas) > 1, $permitidas);

                return true;
            }
        }

        return false;
    }

    /**
     * @return array{mostrar:bool,itens:list<array<string,mixed>>,ativa_id:int,sem_acesso:bool}
     */
    public function estado(): array
    {
        return [
            'mostrar' => BibliotecaContexto::mostrarSeletor(),
            'itens' => BibliotecaContexto::lista(),
            'ativa_id' => (int) (BibliotecaContexto::id() ?? 0),
            'sem_acesso' => $this->model->temEscopo() && BibliotecaContexto::id() === 0,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function bibliotecasDoAdmin(array $user, bool $somenteAtivas): array
    {
        $todas = $this->model->listarBibliotecas($somenteAtivas);
        if ($todas === []) {
            return [];
        }
        if (count($todas) === 1 || $this->veTodas($user)) {
            return $todas;
        }
        $equipe = $this->model->bibliotecasDoUsuario((int) ($user['id'] ?? 0));

        return array_values(array_filter(
            $todas,
            static fn (array $biblioteca): bool => in_array((int) $biblioteca['id'], $equipe, true)
        ));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function bibliotecasDoAluno(int $alunoId): array
    {
        $todas = $this->model->listarBibliotecas(true);
        if (count($todas) <= 1) {
            return $todas;
        }
        $vinculo = $this->model->vinculoAluno($alunoId);
        $segmento = BibliotecaSegmento::deTipo($vinculo['tipo_ensino'] ?? null, $vinculo['serie'] ?? null);
        $unidade = (int) ($vinculo['unidade_id'] ?? 0);
        $filtradas = [];
        foreach ($todas as $biblioteca) {
            $unidadeBiblioteca = (int) ($biblioteca['unidade_id'] ?? 0);
            if ($unidade > 0 && $unidadeBiblioteca > 0 && $unidadeBiblioteca !== $unidade) {
                continue;
            }
            if (!BibliotecaSegmento::atende(BibliotecaSegmento::lista($biblioteca['segmentos'] ?? '[]'), $segmento)) {
                continue;
            }
            $filtradas[] = $biblioteca;
        }

        return $filtradas;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function bibliotecasDoProfessor(int $professorId): array
    {
        $todas = $this->model->listarBibliotecas(true);
        if (count($todas) <= 1) {
            return $todas;
        }
        $unidades = $this->model->unidadesDoProfessor($professorId);
        if ($unidades === []) {
            $semUnidade = array_values(array_filter(
                $todas,
                static fn (array $biblioteca): bool => (int) ($biblioteca['unidade_id'] ?? 0) === 0
            ));

            return $semUnidade !== [] ? $semUnidade : $todas;
        }

        return array_values(array_filter(
            $todas,
            static function (array $biblioteca) use ($unidades): bool {
                $unidade = (int) ($biblioteca['unidade_id'] ?? 0);

                return $unidade === 0 || in_array($unidade, $unidades, true);
            }
        ));
    }

    public function veTodas(array $user): bool
    {
        $perfil = (string) ($user['perfil_admin'] ?? '');

        return in_array($perfil, ['', 'dev', 'diretor', 'coordenador'], true);
    }

    /**
     * @return array{ok:bool,erro?:string,id?:int}
     */
    public function salvar(array $post, ?int $id, array $user): array
    {
        if (!$this->model->temEscopo()) {
            return ['ok' => false, 'erro' => 'Rode a migration da biblioteca antes de cadastrar outra unidade.'];
        }
        $nome = trim((string) ($post['nome'] ?? ''));
        if (mb_strlen($nome) < 2 || mb_strlen($nome) > 120) {
            return ['ok' => false, 'erro' => 'Informe o nome da biblioteca.'];
        }
        $segmentos = BibliotecaSegmento::lista($post['segmentos'] ?? []);
        if ($segmentos === []) {
            return ['ok' => false, 'erro' => 'Marque ao menos um segmento.'];
        }
        $esquema = (string) ($post['esquema_classificacao'] ?? 'cdd');
        if (!in_array($esquema, ['cdd', 'cdd_cor', 'cor', 'cdu'], true)) {
            $esquema = 'cdd';
        }
        $prefixo = strtoupper(trim((string) ($post['tombo_prefixo'] ?? '')));
        if ($prefixo !== '' && !preg_match('/^[A-Z0-9-]{1,10}$/', $prefixo)) {
            return ['ok' => false, 'erro' => 'O prefixo do tombo aceita até 10 letras, números ou hífen.'];
        }
        $proximo = (int) ($post['tombo_proximo'] ?? 1);
        if ($proximo < 1 || $proximo > 9999999) {
            return ['ok' => false, 'erro' => 'Informe o próximo tombo.'];
        }
        $unidadeId = (int) ($post['unidade_id'] ?? 0);
        if ($unidadeId > 0 && !$this->model->unidadeExiste($unidadeId)) {
            return ['ok' => false, 'erro' => 'Unidade não encontrada.'];
        }
        $atual = $id ? $this->model->obterBiblioteca($id) : null;
        if ($id && $atual === null) {
            return ['ok' => false, 'erro' => 'Biblioteca não encontrada.'];
        }
        if ($id && !$this->podeOperar($user, $id)) {
            return ['ok' => false, 'erro' => 'Você não opera esta biblioteca.'];
        }
        if (!$id && !$this->veTodas($user)) {
            return ['ok' => false, 'erro' => 'Só a direção cadastra uma biblioteca nova.'];
        }
        $equipe = $this->model->filtrarUsuariosAdmin($this->ids($post['usuario_id'] ?? []));
        $dados = [
            'unidade_id' => $unidadeId > 0 ? $unidadeId : null,
            'nome' => $nome,
            'segmentos' => json_encode(array_values($segmentos), JSON_UNESCAPED_UNICODE),
            'esquema_classificacao' => $esquema,
            'tombo_prefixo' => $prefixo !== '' ? $prefixo : null,
            'tombo_proximo' => $proximo,
            'ativo' => !empty($post['ativo']) ? 1 : 0,
        ];
        if ($id) {
            $this->model->atualizarBiblioteca($id, $dados);
        } else {
            $id = $this->model->inserirBiblioteca($dados);
        }
        $this->model->substituirEquipe($id, $equipe);

        return ['ok' => true, 'id' => $id];
    }

    public function podeOperar(array $user, int $bibliotecaId): bool
    {
        if ($this->veTodas($user)) {
            return true;
        }
        $visiveis = $this->bibliotecasDoAdmin($user, false);
        foreach ($visiveis as $biblioteca) {
            if ((int) $biblioteca['id'] === $bibliotecaId) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $lista
     */
    private function ligarLista(array $lista, string $sessao): void
    {
        $ativas = array_values(array_filter(
            $lista,
            static fn (array $biblioteca): bool => (int) ($biblioteca['ativo'] ?? 1) === 1
        ));
        if ($ativas === []) {
            BibliotecaContexto::ligar(0, false, []);

            return;
        }
        $escolhida = (int) ($_SESSION[$sessao] ?? 0);
        $ids = array_map(static fn (array $biblioteca): int => (int) $biblioteca['id'], $ativas);
        if (!in_array($escolhida, $ids, true)) {
            $escolhida = $ids[0];
        }
        $_SESSION[$sessao] = $escolhida;
        BibliotecaContexto::ligar($escolhida, count($ativas) > 1, $ativas);
    }

    /**
     * @param mixed $valor
     * @return list<int>
     */
    private function ids($valor): array
    {
        if (!is_array($valor)) {
            return [];
        }
        $ids = [];
        foreach ($valor as $item) {
            $id = (int) $item;
            if ($id > 0) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
