<?php

namespace App\Modulos\AppEduca\Services;

use App\Core\Database;
use App\Modulos\AppEduca\Models\AppEducaConfigModel;
use App\Modulos\AppEduca\Models\AppEducaMasterModel;
use App\Modulos\AppEduca\Models\AppEducaVinculoModel;

/**
 * Contexto escolar do usuário: qual vínculo/escola está ativo, tema, funcionalidades e alunos.
 *
 * O escola_id NUNCA vem do cliente: o cliente envia o uuid do vínculo, e só o vínculo que pertence
 * à conta autenticada (ownership no master) resolve para uma escola.
 */
class AppEducaContextoService
{
    private AppEducaVinculoModel $vinculos;
    private AppEducaConfigModel $config;
    private AppEducaConfigService $configService;
    private AppEducaFeaturesService $features;
    private AppEducaSessaoService $sessoes;

    public function __construct(
        ?AppEducaVinculoModel $vinculos = null,
        ?AppEducaConfigModel $config = null,
        ?AppEducaConfigService $configService = null,
        ?AppEducaFeaturesService $features = null,
        ?AppEducaSessaoService $sessoes = null
    ) {
        $this->vinculos = $vinculos ?? new AppEducaVinculoModel();
        $this->config = $config ?? new AppEducaConfigModel();
        $this->configService = $configService ?? new AppEducaConfigService($this->config);
        $this->features = $features ?? new AppEducaFeaturesService($this->config);
        $this->sessoes = $sessoes ?? new AppEducaSessaoService();
    }

    /**
     * Valida o vínculo informado e devolve vínculo + configuração da escola.
     *
     * @return array{vinculo:array<string,mixed>,config:array<string,mixed>}
     */
    public function resolverVinculo(int $contaId, string $vinculoUuid): array
    {
        $vinculoUuid = strtolower(trim($vinculoUuid));
        if (!AppEducaMasterModel::uuidValido($vinculoUuid)) {
            throw new AppEducaExcecao('invalid_link', 'Vínculo inválido.', 400);
        }
        $vinculo = $this->vinculos->buscarDaConta($vinculoUuid, $contaId);
        if ($vinculo === null) {
            // 404 também quando o vínculo é de outra conta: não revela existência.
            throw new AppEducaExcecao('not_found', 'Vínculo não encontrado.', 404);
        }
        if ($vinculo['status'] !== 'ativo') {
            throw new AppEducaExcecao('link_inactive', 'Este vínculo não está mais ativo.', 403);
        }
        $config = $this->config->buscarEscola((int) $vinculo['escola_id']);
        if ($config === null || (int) $config['master_autoriza'] !== 1) {
            throw new AppEducaExcecao('not_authorized_by_master', 'O App Educa não está autorizado para esta escola.', 403);
        }
        if ((int) $config['escola_habilita'] !== 1 || !$this->configService->appAtivo() || (int) $config['escola_ativa'] !== 1) {
            throw new AppEducaExcecao('school_unavailable', 'O App Educa está indisponível nesta escola.', 403);
        }
        return ['vinculo' => $vinculo, 'config' => $config];
    }

    /** Confirma que o responsável ainda existe e está ativo no tenant. */
    public function responsavelAtivo(Database $db, int $responsavelId): ?array
    {
        $linha = $db->fetch(
            'SELECT id, nome, email, telefone FROM responsaveis WHERE id = :id AND ativo = 1 LIMIT 1',
            ['id' => $responsavelId]
        );
        return is_array($linha) ? $linha : null;
    }

    /** Persiste o vínculo escolhido na sessão (ex.: reabrir o app já na escola certa). */
    public function selecionar(string $sessaoId, int $contaId, string $vinculoUuid): array
    {
        $resolvido = $this->resolverVinculo($contaId, $vinculoUuid);
        $this->sessoes->selecionarVinculo($sessaoId, (int) $resolvido['vinculo']['id']);
        return $resolvido;
    }

    /**
     * Contexto completo do vínculo (a conexão do tenant já deve ser a corrente).
     *
     * @param array{vinculo:array<string,mixed>,config:array<string,mixed>} $resolvido
     * @return array<string, mixed>
     */
    public function montar(array $resolvido, Database $db): array
    {
        $vinculo = $resolvido['vinculo'];
        $config = $resolvido['config'];
        $responsavel = $this->responsavelAtivo($db, (int) $vinculo['responsavel_id']);

        $efetivas = $this->features->efetivas($config);
        return [
            'vinculo_id' => (string) $vinculo['uuid'],
            'school' => $this->configService->identidadePublica($config),
            'theme' => $this->tema($config),
            // Contrato do app: lista das chaves habilitadas.
            'features' => array_values(array_keys(array_filter($efetivas))),
            'responsible' => $responsavel !== null ? [
                'name' => (string) $responsavel['nome'],
                'email' => $responsavel['email'] !== null ? (string) $responsavel['email'] : null,
            ] : null,
            'students' => $this->alunos($db, (int) $vinculo['responsavel_id'], $config),
        ];
    }

    /** @return array<string, string> {primary, primary_color} ou vazio se a escola não definiu cor */
    public function tema(array $config): array
    {
        return $this->configService->identidadePublica($config)['theme'];
    }

    /**
     * Alunos que o responsável pode acessar (mesma política e formato da API WL).
     * photo_url sempre no domínio da escola — a API Educa não serve o storage do tenant.
     *
     * @param array<string, mixed>|null $config meta da escola (dominio/slug) para absolutizar mídia
     * @return list<array<string, mixed>>
     */
    public function alunos(Database $db, int $responsavelId, ?array $config = null): array
    {
        if (!class_exists('ParentStudentAccessPolicy', true)) {
            require_once dirname(__DIR__, 3) . '/Policies/ParentStudentAccessPolicy.php';
        }
        $alunos = (new \ParentStudentAccessPolicy($db))->studentsFor($responsavelId);
        $meta = $config ?? [];
        $configService = $this->configService;
        return array_map(static function (array $a) use ($meta, $configService): array {
            $foto = $configService->urlMidiaEscola(
                !empty($a['foto_url']) ? (string) $a['foto_url'] : null,
                $meta
            );
            return [
                'id' => (int) $a['id'],
                'name' => (string) $a['nome'],
                'photo_url' => $foto,
                'class' => $a['turma_id'] !== null ? [
                    'id' => (int) $a['turma_id'],
                    'name' => $a['class_name'] !== null ? (string) $a['class_name'] : null,
                    'grade' => $a['class_grade'] !== null ? (string) $a['class_grade'] : null,
                ] : null,
            ];
        }, $alunos);
    }

    /** Vínculo ativo guardado na sessão, se ainda válido. @return array<string,mixed>|null linha do vínculo */
    public function vinculoDaSessao(int $contaId, ?int $vinculoId): ?array
    {
        if ($vinculoId === null || $vinculoId <= 0) {
            return null;
        }
        $vinculo = $this->vinculos->buscarPorId($vinculoId);
        if ($vinculo === null || (int) $vinculo['conta_id'] !== $contaId || $vinculo['status'] !== 'ativo') {
            return null;
        }
        return $vinculo;
    }
}
