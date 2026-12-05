<?php

namespace App\Modulos\AppEduca\Services;

use App\Modulos\AppEduca\Models\AppEducaConviteModel;
use App\Modulos\AppEduca\Models\AppEducaMasterModel;

/**
 * Convites de vínculo emitidos pelo admin da escola para um responsável específico.
 * O token em claro é exibido uma única vez; o banco guarda só o sha256.
 */
class AppEducaConviteService
{
    private AppEducaConviteModel $convites;
    private AppEducaTenantService $tenant;
    private AppEducaAuditoriaService $auditoria;

    public function __construct(?AppEducaConviteModel $convites = null, ?AppEducaTenantService $tenant = null, ?AppEducaAuditoriaService $auditoria = null)
    {
        $this->convites = $convites ?? new AppEducaConviteModel();
        $this->tenant = $tenant ?? new AppEducaTenantService();
        $this->auditoria = $auditoria ?? new AppEducaAuditoriaService();
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', trim($token));
    }

    /**
     * @return array<string, mixed>|null convite ativo, não expirado e com usos disponíveis
     */
    public static function buscarValido(AppEducaConviteModel $model, string $token): ?array
    {
        $token = trim($token);
        if (preg_match('/^[a-f0-9]{48}$/', $token) !== 1) {
            return null;
        }
        $convite = $model->buscarPorTokenHash(self::hashToken($token));
        if ($convite === null || $convite['status'] !== 'ativo') {
            return null;
        }
        if (strtotime((string) $convite['expira_em']) <= time() || (int) $convite['usos'] >= (int) $convite['max_usos']) {
            return null;
        }
        return $convite;
    }

    /**
     * @return array{id:string,token:string,link:?string,expira_em:string,responsavel:array{id:int,nome:string}}
     */
    public function criar(int $escolaId, int $responsavelId, ?string $descricao, ?int $usuarioId, int $diasValidade = 7, int $maxUsos = 1): array
    {
        $responsavel = $this->responsavel($escolaId, $responsavelId);
        if ($responsavel === null) {
            throw new AppEducaExcecao('validation_error', 'Responsável não encontrado ou inativo.', 422, ['responsavel_id' => 'Responsável inválido.']);
        }
        $diasValidade = max(1, min(30, $diasValidade));
        $maxUsos = max(1, min(5, $maxUsos));
        $token = bin2hex(random_bytes(24));
        $expiraEm = AppEducaMasterModel::agora($diasValidade * 86400);
        $descricao = $descricao !== null ? mb_substr(trim(strip_tags($descricao)), 0, 160) : null;
        $id = $this->convites->criar($escolaId, $responsavelId, self::hashToken($token), $descricao !== '' ? $descricao : null, $usuarioId, $expiraEm, $maxUsos);
        $convite = $this->convites->buscarDaEscola($id, $escolaId);
        $this->auditoria->registrar('convite_criado', [
            'escola_id' => $escolaId, 'ator' => 'escola', 'ator_id' => $usuarioId,
            'detalhes' => ['responsavel_id' => $responsavelId, 'convite_id' => $id],
        ]);

        return [
            'id' => (string) ($convite['uuid'] ?? ''),
            'token' => $token,
            'link' => self::montarLink($token),
            'expira_em' => date(DATE_ATOM, strtotime($expiraEm)),
            'responsavel' => ['id' => (int) $responsavel['id'], 'nome' => (string) $responsavel['nome']],
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listar(int $escolaId): array
    {
        $convites = $this->convites->listarDaEscola($escolaId);
        $this->convites->marcarExpirados();
        if ($convites === []) {
            return [];
        }
        $nomes = $this->nomesDeResponsaveis($escolaId, array_map(static fn (array $c): int => (int) $c['responsavel_id'], $convites));
        foreach ($convites as &$c) {
            $c['responsavel_nome'] = $nomes[(int) $c['responsavel_id']] ?? '—';
            if ($c['status'] === 'ativo' && strtotime((string) $c['expira_em']) <= time()) {
                $c['status'] = 'expirado';
            }
        }
        unset($c);
        return $convites;
    }

    public function revogar(int $escolaId, int $conviteId, ?int $usuarioId): bool
    {
        $ok = $this->convites->revogar($conviteId, $escolaId);
        if ($ok) {
            $this->auditoria->registrar('convite_revogado', [
                'escola_id' => $escolaId, 'ator' => 'escola', 'ator_id' => $usuarioId, 'detalhes' => ['convite_id' => $conviteId],
            ]);
        }
        return $ok;
    }

    /**
     * Busca responsáveis ativos da escola para o admin escolher no convite.
     * Aceita nome/e-mail/CPF do responsável ou nome do aluno vinculado.
     *
     * @return list<array{id:int,nome:string,email:?string,cpf_mascarado:?string,alunos:list<string>}>
     */
    public function buscarResponsaveis(int $escolaId, string $termo, int $limite = 20): array
    {
        $termo = trim($termo);
        if (mb_strlen($termo) < 2) {
            return [];
        }
        $limite = max(1, min(40, $limite));
        $db = $this->tenant->conexao($escolaId);
        $like = '%' . addcslashes($termo, '%_\\') . '%';
        $digitos = preg_replace('/\D+/', '', $termo) ?? '';
        $params = [
            'nome' => $like,
            'email' => $like,
            'aluno' => $like,
        ];
        $filtroCpf = '';
        if (strlen($digitos) >= 3) {
            $filtroCpf = ' OR REPLACE(REPLACE(REPLACE(COALESCE(r.cpf, \'\'), \'.\', \'\'), \'-\', \'\'), \' \', \'\') LIKE :cpf';
            $params['cpf'] = '%' . $digitos . '%';
        }

        $linhas = $db->fetchAll(
            "SELECT DISTINCT r.id, r.nome, r.email, r.cpf
             FROM responsaveis r
             LEFT JOIN alunos_responsaveis ar ON ar.responsavel_id = r.id AND ar.ativo = 1
             LEFT JOIN alunos a ON a.id = ar.aluno_id AND a.ativo = 1
             WHERE r.ativo = 1
               AND (
                    r.nome LIKE :nome
                 OR COALESCE(r.email, '') LIKE :email
                 OR COALESCE(a.nome, '') LIKE :aluno
                 {$filtroCpf}
               )
             ORDER BY r.nome ASC
             LIMIT {$limite}",
            $params
        );
        if ($linhas === []) {
            return [];
        }

        $ids = array_map(static fn (array $l): int => (int) $l['id'], $linhas);
        $alunosPorResponsavel = $this->alunosDosResponsaveis($db, $ids);

        return array_map(static function (array $l) use ($alunosPorResponsavel): array {
            $id = (int) $l['id'];
            $cpf = preg_replace('/\D+/', '', (string) ($l['cpf'] ?? '')) ?? '';
            return [
                'id' => $id,
                'nome' => (string) $l['nome'],
                'email' => $l['email'] !== null && $l['email'] !== '' ? (string) $l['email'] : null,
                'cpf_mascarado' => strlen($cpf) === 11
                    ? '***.' . substr($cpf, 3, 3) . '.***-' . substr($cpf, 9, 2)
                    : null,
                'alunos' => $alunosPorResponsavel[$id] ?? [],
            ];
        }, $linhas);
    }

    /**
     * @param list<int> $responsavelIds
     * @return array<int, list<string>>
     */
    private function alunosDosResponsaveis(\App\Core\Database $db, array $responsavelIds): array
    {
        $responsavelIds = array_values(array_unique(array_filter($responsavelIds, static fn (int $v): bool => $v > 0)));
        if ($responsavelIds === []) {
            return [];
        }
        $params = [];
        $marcadores = [];
        foreach ($responsavelIds as $i => $id) {
            $marcadores[] = ':r' . $i;
            $params['r' . $i] = $id;
        }
        $linhas = $db->fetchAll(
            'SELECT ar.responsavel_id, a.nome
             FROM alunos_responsaveis ar
             INNER JOIN alunos a ON a.id = ar.aluno_id AND a.ativo = 1
             WHERE ar.ativo = 1 AND ar.responsavel_id IN (' . implode(',', $marcadores) . ')
             ORDER BY a.nome ASC',
            $params
        );
        $mapa = [];
        foreach ($linhas as $linha) {
            $rid = (int) $linha['responsavel_id'];
            $nome = trim((string) ($linha['nome'] ?? ''));
            if ($nome === '') {
                continue;
            }
            $mapa[$rid] ??= [];
            if (!in_array($nome, $mapa[$rid], true)) {
                $mapa[$rid][] = $nome;
            }
        }
        return $mapa;
    }

    public static function montarLink(string $token): ?string
    {
        $dominio = trim((string) env('APP_EDUCA_DOMAIN', ''));
        $dominio = preg_replace('#^https?://#i', '', $dominio) ?? '';
        $dominio = trim($dominio, '/');
        if ($dominio === '' || preg_match('/^[A-Za-z0-9.-]+(:\d+)?$/', $dominio) !== 1) {
            return null;
        }
        return 'https://' . $dominio . '/convite/' . $token;
    }

    /** @return array<string, mixed>|null */
    private function responsavel(int $escolaId, int $responsavelId): ?array
    {
        if ($responsavelId <= 0) {
            return null;
        }
        $db = $this->tenant->conexao($escolaId);
        $linha = $db->fetch('SELECT id, nome FROM responsaveis WHERE id = :id AND ativo = 1 LIMIT 1', ['id' => $responsavelId]);
        return is_array($linha) ? $linha : null;
    }

    /**
     * @param list<int> $ids
     * @return array<int, string>
     */
    private function nomesDeResponsaveis(int $escolaId, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (int $v): bool => $v > 0)));
        if ($ids === []) {
            return [];
        }
        $params = [];
        $marcadores = [];
        foreach ($ids as $i => $id) {
            $marcadores[] = ':i' . $i;
            $params['i' . $i] = $id;
        }
        $db = $this->tenant->conexao($escolaId);
        $linhas = $db->fetchAll('SELECT id, nome FROM responsaveis WHERE id IN (' . implode(',', $marcadores) . ')', $params);
        $mapa = [];
        foreach ($linhas as $l) {
            $mapa[(int) $l['id']] = (string) $l['nome'];
        }
        return $mapa;
    }
}
