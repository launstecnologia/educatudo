<?php

namespace App\Modulos\AppEduca\Services;

use App\Core\Database;
use App\Modulos\AppEduca\Models\AppEducaConfigModel;
use App\Modulos\AppEduca\Models\AppEducaConviteModel;
use App\Modulos\AppEduca\Models\AppEducaVinculoModel;

/**
 * Vínculo conta global ↔ responsável de uma escola.
 *
 * Só nasce de um ato explícito e comprovado:
 *  - convite emitido pela escola para aquele responsável (posse do token), ou
 *  - código da escola + CPF + senha do responsável conferidos no banco do tenant (password_verify).
 * Nunca por correspondência automática de CPF, e-mail ou telefone.
 */
class AppEducaVinculoService
{
    private AppEducaVinculoModel $vinculos;
    private AppEducaConviteModel $convites;
    private AppEducaConfigModel $config;
    private AppEducaConfigService $configService;
    private AppEducaTenantService $tenant;
    private AppEducaSessaoService $sessoes;
    private AppEducaAuditoriaService $auditoria;
    private AppEducaLimiteTaxaService $limite;

    public function __construct(
        ?AppEducaVinculoModel $vinculos = null,
        ?AppEducaConviteModel $convites = null,
        ?AppEducaConfigModel $config = null,
        ?AppEducaConfigService $configService = null,
        ?AppEducaTenantService $tenant = null,
        ?AppEducaSessaoService $sessoes = null,
        ?AppEducaAuditoriaService $auditoria = null,
        ?AppEducaLimiteTaxaService $limite = null
    ) {
        $this->vinculos = $vinculos ?? new AppEducaVinculoModel();
        $this->convites = $convites ?? new AppEducaConviteModel();
        $this->config = $config ?? new AppEducaConfigModel();
        $this->configService = $configService ?? new AppEducaConfigService($this->config);
        $this->tenant = $tenant ?? new AppEducaTenantService();
        $this->sessoes = $sessoes ?? new AppEducaSessaoService();
        $this->auditoria = $auditoria ?? new AppEducaAuditoriaService();
        $this->limite = $limite ?? new AppEducaLimiteTaxaService();
    }

    /**
     * @param array<string, mixed> $conta
     * @return array<string, mixed> vínculo serializado
     */
    public function vincularPorConvite(array $conta, string $token): array
    {
        $contaId = (int) $conta['id'];
        $this->exigirEmailVerificado($conta);
        $this->limite->exigir('link_conta', (string) $contaId, 10, 900);
        $this->limite->exigir('link_ip', AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido', 30, 900);

        $convite = AppEducaConviteService::buscarValido($this->convites, $token);
        $escolaId = $convite !== null ? (int) $convite['escola_id'] : 0;
        $config = $convite !== null ? $this->config->buscarEscola($escolaId) : null;
        if ($convite === null || $config === null || !$this->configService->disponivel($config) || (int) $config['permite_convite'] !== 1) {
            $this->auditoria->registrar('vinculo_convite_invalido', ['conta_id' => $contaId]);
            throw new AppEducaExcecao('invite_invalid', 'Convite inválido, expirado ou indisponível.', 422);
        }

        $responsavelId = (int) $convite['responsavel_id'];
        $db = $this->tenant->conexao($escolaId);
        $responsavel = $db->fetch('SELECT id, nome FROM responsaveis WHERE id = :id AND ativo = 1 LIMIT 1', ['id' => $responsavelId]);
        if (!$responsavel) {
            throw new AppEducaExcecao('invite_invalid', 'Convite inválido, expirado ou indisponível.', 422);
        }

        $vinculo = $this->vinculos->transacao(function () use ($contaId, $escolaId, $responsavelId, $convite) {
            $existente = $this->vinculos->buscarPorEscolaResponsavel($escolaId, $responsavelId);
            if ($existente !== null && $existente['status'] === 'ativo' && (int) $existente['conta_id'] === $contaId) {
                return $existente; // idempotente: não consome o convite de novo
            }
            $this->validarSlot($existente);
            if (!$this->convites->consumirUso((int) $convite['id'], $contaId)) {
                throw new AppEducaExcecao('invite_invalid', 'Convite inválido, expirado ou já utilizado.', 422);
            }
            return $this->gravar($existente, $contaId, $escolaId, $responsavelId, 'convite', (int) $convite['id']);
        });

        $this->auditoria->registrar('vinculo_criado', [
            'conta_id' => $contaId, 'escola_id' => $escolaId, 'vinculo_id' => (int) $vinculo['id'], 'detalhes' => ['origem' => 'convite'],
        ]);
        return $this->serializar($vinculo, $config);
    }

    /**
     * @param array<string, mixed> $conta
     * @return array<string, mixed> vínculo serializado
     */
    public function vincularPorCodigo(array $conta, string $codigoEscola, string $cpf, string $senha): array
    {
        $contaId = (int) $conta['id'];
        $this->exigirEmailVerificado($conta);
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('link_conta', (string) $contaId, 10, 900);
        $this->limite->exigir('link_ip', $ip, 30, 900);

        $codigo = AppEducaDescobertaEscolaService::normalizarCodigo($codigoEscola);
        $cpfDigitos = preg_replace('/\D+/', '', $cpf) ?? '';
        if (strlen($codigo) !== 8 || strlen($cpfDigitos) !== 11 || $senha === '') {
            throw new AppEducaExcecao('validation_error', 'Informe o código da escola, o CPF e a senha do responsável.', 422);
        }

        $falha = new AppEducaExcecao('link_failed', 'Não foi possível vincular com os dados informados.', 422);
        $config = $this->config->buscarPorCodigo($codigo);
        if ($config === null || !$this->configService->disponivel($config) || (int) $config['permite_codigo'] !== 1) {
            throw $falha;
        }
        $escolaId = (int) $config['escola_id'];
        // Limite por alvo: impede adivinhar a senha de um CPF por várias contas/IPs.
        $this->limite->exigir('link_alvo', $escolaId . '|' . $cpfDigitos, 5, 900);

        $db = $this->tenant->conexao($escolaId);
        $responsavel = $this->buscarResponsavelPorCpf($db, $cpfDigitos);
        if ($responsavel === null || !password_verify($senha, (string) ($responsavel['senha_hash'] ?? ''))) {
            $this->auditoria->registrar('vinculo_credenciais_invalidas', ['conta_id' => $contaId, 'escola_id' => $escolaId]);
            throw $falha;
        }
        $this->limite->limpar('link_alvo', $escolaId . '|' . $cpfDigitos);
        $responsavelId = (int) $responsavel['id'];

        $vinculo = $this->vinculos->transacao(function () use ($contaId, $escolaId, $responsavelId) {
            $existente = $this->vinculos->buscarPorEscolaResponsavel($escolaId, $responsavelId);
            if ($existente !== null && $existente['status'] === 'ativo' && (int) $existente['conta_id'] === $contaId) {
                return $existente;
            }
            $this->validarSlot($existente);
            return $this->gravar($existente, $contaId, $escolaId, $responsavelId, 'codigo_escola', null);
        });

        $this->auditoria->registrar('vinculo_criado', [
            'conta_id' => $contaId, 'escola_id' => $escolaId, 'vinculo_id' => (int) $vinculo['id'], 'detalhes' => ['origem' => 'codigo_escola'],
        ]);
        return $this->serializar($vinculo, $config);
    }

    /** O próprio usuário remove o vínculo (ownership pelo uuid + conta). */
    public function desvincular(int $contaId, string $vinculoUuid): void
    {
        if (!\App\Modulos\AppEduca\Models\AppEducaMasterModel::uuidValido($vinculoUuid)) {
            throw new AppEducaExcecao('not_found', 'Vínculo não encontrado.', 404);
        }
        $vinculo = $this->vinculos->buscarDaConta($vinculoUuid, $contaId);
        if ($vinculo === null) {
            throw new AppEducaExcecao('not_found', 'Vínculo não encontrado.', 404);
        }
        if ($vinculo['status'] !== 'revogado') {
            $this->vinculos->revogar((int) $vinculo['id'], 'conta');
            $this->sessoes->limparSelecaoDoVinculo((int) $vinculo['id']);
            $this->auditoria->registrar('vinculo_removido_pela_conta', [
                'conta_id' => $contaId, 'escola_id' => (int) $vinculo['escola_id'], 'vinculo_id' => (int) $vinculo['id'],
            ]);
        }
    }

    /** A escola remove ou bloqueia um vínculo (painel admin). */
    public function revogarPelaEscola(int $escolaId, int $vinculoId, ?int $usuarioId, bool $bloquear = false): bool
    {
        $vinculo = $this->vinculos->buscarDaEscola($vinculoId, $escolaId);
        if ($vinculo === null) {
            return false;
        }
        if ($bloquear) {
            $this->vinculos->atualizarStatus($vinculoId, 'bloqueado');
        } else {
            $this->vinculos->revogar($vinculoId, 'escola');
        }
        $this->sessoes->limparSelecaoDoVinculo($vinculoId);
        $this->auditoria->registrar($bloquear ? 'vinculo_bloqueado_pela_escola' : 'vinculo_revogado_pela_escola', [
            'conta_id' => (int) $vinculo['conta_id'], 'escola_id' => $escolaId, 'vinculo_id' => $vinculoId,
            'ator' => 'escola', 'ator_id' => $usuarioId,
        ]);
        return true;
    }

    /** Desbloqueia: devolve o vínculo ao estado revogado, exigindo novo ato de vínculo. */
    public function desbloquearPelaEscola(int $escolaId, int $vinculoId, ?int $usuarioId): bool
    {
        $vinculo = $this->vinculos->buscarDaEscola($vinculoId, $escolaId);
        if ($vinculo === null || $vinculo['status'] !== 'bloqueado') {
            return false;
        }
        $this->vinculos->revogar($vinculoId, 'escola');
        $this->auditoria->registrar('vinculo_desbloqueado_pela_escola', [
            'conta_id' => (int) $vinculo['conta_id'], 'escola_id' => $escolaId, 'vinculo_id' => $vinculoId,
            'ator' => 'escola', 'ator_id' => $usuarioId,
        ]);
        return true;
    }

    /**
     * Lista da escola enriquecida com o nome do responsável (lido do tenant).
     *
     * @return list<array<string, mixed>>
     */
    public function listarDaEscola(int $escolaId): array
    {
        $linhas = $this->vinculos->listarDaEscola($escolaId);
        if ($linhas === []) {
            return [];
        }
        $ids = array_values(array_unique(array_map(static fn (array $l): int => (int) $l['responsavel_id'], $linhas)));
        $params = [];
        $marcadores = [];
        foreach ($ids as $i => $id) {
            $marcadores[] = ':i' . $i;
            $params['i' . $i] = $id;
        }
        $nomes = [];
        try {
            $db = $this->tenant->conexao($escolaId);
            foreach ($db->fetchAll('SELECT id, nome FROM responsaveis WHERE id IN (' . implode(',', $marcadores) . ')', $params) as $r) {
                $nomes[(int) $r['id']] = (string) $r['nome'];
            }
        } catch (\Throwable $e) {
            error_log('[AppEduca] não foi possível ler responsáveis: ' . $e->getMessage());
        }
        foreach ($linhas as &$l) {
            $l['responsavel_nome'] = $nomes[(int) $l['responsavel_id']] ?? '—';
        }
        unset($l);
        return $linhas;
    }

    /** @return array<string, int> */
    public function contagem(int $escolaId): array
    {
        return $this->vinculos->contarPorEscola($escolaId);
    }

    /**
     * Vínculos ativos da conta no formato do contrato (/vinculos), com os alunos de cada escola.
     * Sem escola_id nem responsavel_id. Escola fora do ar volta com students vazio e available=false.
     *
     * @return list<array<string, mixed>>
     */
    public function listarDaConta(int $contaId): array
    {
        $saida = [];
        foreach ($this->vinculos->listarDaConta($contaId, true) as $l) {
            $disponivel = (int) $l['escola_ativa'] === 1 && (int) $l['master_autoriza'] === 1 && (int) $l['escola_habilita'] === 1;
            $metaEscola = [
                'escola_id' => (int) $l['escola_id'],
                'escola_slug' => (string) ($l['escola_slug'] ?? ''),
                'escola_dominio' => (string) ($l['escola_dominio'] ?? ''),
                'codigo_escola' => $l['codigo_escola'],
                'nome_exibicao' => $l['nome_exibicao'],
                'escola_nome' => $l['escola_nome'],
                'cor_primaria' => $l['cor_primaria'],
                'logo_url' => $l['logo_url'],
                'mensagem_boas_vindas' => null,
                'permite_codigo' => 1,
                'permite_convite' => 1,
            ];
            $identidade = $this->configService->identidadePublica($metaEscola);
            $saida[] = [
                'id' => (string) $l['uuid'],
                'status' => (string) $l['status'],
                'origin' => (string) $l['origem'],
                'linked_at' => $this->iso($l['vinculado_em']),
                'last_access_at' => $this->iso($l['ultimo_acesso_em']),
                'available' => $disponivel,
                'school' => $identidade,
                'students' => $disponivel
                    ? $this->alunosDoVinculo((int) $l['escola_id'], (int) $l['responsavel_id'], $metaEscola)
                    : [],
            ];
        }
        return $saida;
    }

    /**
     * @param array<string, mixed> $metaEscola
     * @return list<array<string, mixed>>
     */
    private function alunosDoVinculo(int $escolaId, int $responsavelId, array $metaEscola = []): array
    {
        try {
            return (new AppEducaContextoService())->alunos(
                $this->tenant->conexao($escolaId),
                $responsavelId,
                $metaEscola
            );
        } catch (\Throwable $e) {
            error_log('[AppEduca] não foi possível ler alunos da escola ' . $escolaId . ': ' . $e->getMessage());
            return [];
        }
    }

    /**
     * @param array<string, mixed> $conta
     */
    private function exigirEmailVerificado(array $conta): void
    {
        if (AppEducaContaService::verificacaoEmailObrigatoria() && $conta['email_verificado_em'] === null) {
            throw new AppEducaExcecao('email_not_verified', 'Confirme seu e-mail antes de vincular uma escola.', 403);
        }
    }

    /**
     * @param array<string, mixed>|null $existente
     */
    private function validarSlot(?array $existente): void
    {
        if ($existente === null) {
            return;
        }
        if ($existente['status'] === 'bloqueado') {
            throw new AppEducaExcecao('link_blocked', 'Este responsável está bloqueado nesta escola. Procure a secretaria.', 403);
        }
        if (in_array($existente['status'], ['ativo', 'pendente'], true)) {
            throw new AppEducaExcecao('already_linked', 'Este responsável já está vinculado a outra conta do App Educa. Peça à escola para remover o vínculo anterior.', 409);
        }
    }

    /**
     * @param array<string, mixed>|null $existente
     * @return array<string, mixed>
     */
    private function gravar(?array $existente, int $contaId, int $escolaId, int $responsavelId, string $origem, ?int $conviteId): array
    {
        try {
            if ($existente !== null) {
                $this->vinculos->reativar((int) $existente['id'], $contaId, $origem, $conviteId);
                $id = (int) $existente['id'];
            } else {
                $id = $this->vinculos->criar($contaId, $escolaId, $responsavelId, $origem, $conviteId);
            }
        } catch (\PDOException $e) {
            if ((string) $e->getCode() === '23000') {
                throw new AppEducaExcecao('already_linked', 'Este responsável já está vinculado.', 409);
            }
            throw $e;
        }
        $vinculo = $this->vinculos->buscarPorId($id);
        if ($vinculo === null) {
            throw new \RuntimeException('Vínculo não encontrado após gravação.');
        }
        return $vinculo;
    }

    /**
     * Valida o token de convite e devolve escola + responsável (para entrarPeloConvite).
     * Não consome o convite — o consumo fica em vincularPorConvite.
     *
     * @return array{config: array<string,mixed>, responsavel: array<string,mixed>, convite: array<string,mixed>}
     */
    public function prepararEntradaPorConvite(string $token): array
    {
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('link_ip', $ip, 30, 900);

        $convite = AppEducaConviteService::buscarValido($this->convites, $token);
        $escolaId = $convite !== null ? (int) $convite['escola_id'] : 0;
        $config = $convite !== null ? $this->config->buscarEscola($escolaId) : null;
        if ($convite === null || $config === null || !$this->configService->disponivel($config) || (int) $config['permite_convite'] !== 1) {
            throw new AppEducaExcecao('invite_invalid', 'Convite inválido, expirado ou indisponível.', 422);
        }

        $responsavelId = (int) $convite['responsavel_id'];
        $db = $this->tenant->conexao($escolaId);
        $responsavel = $db->fetch(
            'SELECT id, nome, email FROM responsaveis WHERE id = :id AND ativo = 1 LIMIT 1',
            ['id' => $responsavelId]
        );
        if (!$responsavel) {
            throw new AppEducaExcecao('invite_invalid', 'Convite inválido, expirado ou indisponível.', 422);
        }

        return ['config' => $config, 'responsavel' => $responsavel, 'convite' => $convite];
    }

    /**
     * Entrada sem conta global: prova CPF+senha na escola, devolve dados do responsável
     * para criar/abrir a conta App Educa e vincular.
     *
     * @return array{config: array<string,mixed>, responsavel: array<string,mixed>}
     */
    public function autenticarResponsavelNaEscola(string $codigoEscola, string $cpf, string $senha): array
    {
        $ip = AppEducaLimiteTaxaService::ipCliente() ?? 'desconhecido';
        $this->limite->exigir('link_ip', $ip, 30, 900);

        $codigo = AppEducaDescobertaEscolaService::normalizarCodigo($codigoEscola);
        $cpfDigitos = preg_replace('/\D+/', '', $cpf) ?? '';
        if (strlen($codigo) !== 8 || strlen($cpfDigitos) !== 11 || $senha === '') {
            throw new AppEducaExcecao('validation_error', 'Informe o código da escola, o CPF e a senha do responsável.', 422);
        }

        $falha = new AppEducaExcecao('link_failed', 'Não foi possível entrar com os dados informados.', 422);
        $config = $this->config->buscarPorCodigo($codigo);
        if ($config === null || !$this->configService->disponivel($config) || (int) $config['permite_codigo'] !== 1) {
            throw $falha;
        }
        $escolaId = (int) $config['escola_id'];
        $this->limite->exigir('link_alvo', $escolaId . '|' . $cpfDigitos, 5, 900);

        $db = $this->tenant->conexao($escolaId);
        $responsavel = $this->buscarResponsavelPorCpf($db, $cpfDigitos);
        if ($responsavel === null || !password_verify($senha, (string) ($responsavel['senha_hash'] ?? ''))) {
            $this->auditoria->registrar('entrada_escola_credenciais_invalidas', ['escola_id' => $escolaId]);
            throw $falha;
        }
        $this->limite->limpar('link_alvo', $escolaId . '|' . $cpfDigitos);

        return ['config' => $config, 'responsavel' => $responsavel];
    }

    /**
     * Cria/reativa o vínculo para uma conta já autenticada (após entrarPelaEscola).
     *
     * @param array<string, mixed> $conta
     * @param array<string, mixed> $config
     * @param array<string, mixed> $responsavel
     * @return array<string, mixed>
     */
    public function vincularContaAoResponsavel(array $conta, array $config, array $responsavel, string $origem = 'codigo_escola'): array
    {
        $contaId = (int) $conta['id'];
        $escolaId = (int) $config['escola_id'];
        $responsavelId = (int) $responsavel['id'];

        $vinculo = $this->vinculos->transacao(function () use ($contaId, $escolaId, $responsavelId, $origem) {
            $existente = $this->vinculos->buscarPorEscolaResponsavel($escolaId, $responsavelId);
            if ($existente !== null && $existente['status'] === 'ativo' && (int) $existente['conta_id'] === $contaId) {
                return $existente;
            }
            $this->validarSlot($existente);
            return $this->gravar($existente, $contaId, $escolaId, $responsavelId, $origem, null);
        });

        $this->auditoria->registrar('vinculo_criado', [
            'conta_id' => $contaId, 'escola_id' => $escolaId, 'vinculo_id' => (int) $vinculo['id'],
            'detalhes' => ['origem' => $origem],
        ]);
        return $this->serializar($vinculo, $config);
    }

    /** @return array<string, mixed>|null apenas se houver exatamente 1 responsável ativo com o CPF */
    private function buscarResponsavelPorCpf(Database $db, string $cpfDigitos): ?array
    {
        $formatado = substr($cpfDigitos, 0, 3) . '.' . substr($cpfDigitos, 3, 3) . '.' . substr($cpfDigitos, 6, 3) . '-' . substr($cpfDigitos, 9, 2);
        $linhas = $db->fetchAll(
            'SELECT id, nome, email, senha_hash FROM responsaveis
             WHERE (cpf = :cpf_digitos OR cpf = :cpf_formatado) AND ativo = 1 LIMIT 2',
            ['cpf_digitos' => $cpfDigitos, 'cpf_formatado' => $formatado]
        );
        return count($linhas) === 1 ? $linhas[0] : null;
    }

    /**
     * @param array<string, mixed> $vinculo
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private function serializar(array $vinculo, array $config): array
    {
        return [
            'id' => (string) $vinculo['uuid'],
            'status' => (string) $vinculo['status'],
            'origin' => (string) $vinculo['origem'],
            'linked_at' => $this->iso($vinculo['vinculado_em'] ?? null),
            'available' => true,
            'school' => $this->configService->identidadePublica($config),
            'students' => $this->alunosDoVinculo(
                (int) $vinculo['escola_id'],
                (int) $vinculo['responsavel_id'],
                $config
            ),
        ];
    }

    private function iso($valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        $t = strtotime((string) $valor);
        return $t === false ? null : date(DATE_ATOM, $t);
    }
}
