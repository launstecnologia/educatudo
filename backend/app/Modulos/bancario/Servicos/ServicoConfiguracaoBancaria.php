<?php

namespace App\Modulos\Bancario\Servicos;

use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Dominio\Escola\Services\BeneficiarioUnidadeService;
use App\Modulos\Bancario\Catalogo\CatalogoInstituicoes;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ClienteOAuthBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\ConfiguracaoBancariaRepositorio;
use App\Modulos\Bancario\Seguranca\CofreBancario;
use App\Modulos\Bancario\Seguranca\SanitizadorBancario;
use PDO;

/**
 * Grava a escolha de banco da escola. Não emite cobrança.
 * No Banco do Brasil, o sandbox só pede o token OAuth do contrato.
 * O beneficiário vem da unidade vinculada à conta; a conta não guarda CNPJ nem razão social.
 */
final class ServicoConfiguracaoBancaria
{
    /** Bancos que a escola pode cadastrar nesta tela. */
    public const PROVEDORES_ESCOLA = ['banco_do_brasil', 'itau', 'asaas'];

    private const TIPOS_CONTA = ['corrente', 'poupanca', 'pagamento'];

    public function __construct(
        private readonly ConfiguracaoBancariaRepositorio $repositorio,
        private readonly RegistroProvedores $registro,
        private readonly ?PDO $master = null,
        private readonly ?ClienteOAuthBancoDoBrasil $oauth = null,
        private readonly ?BeneficiarioUnidadeService $beneficiarios = null
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function unidades(): array
    {
        return $this->beneficiarios?->listarAtivas() ?? [];
    }

    public function suportaUnidade(): bool
    {
        return $this->repositorio->suportaUnidade();
    }

    /** @return list<array<string,mixed>> */
    public function instituicoesNaTela(): array
    {
        $lista = [];
        foreach (CatalogoInstituicoes::paraEscola() as $item) {
            if (!$item['suportada'] || !$this->habilitado($item['codigo'])) {
                continue;
            }
            $provedor = $this->registro->obter($item['codigo'], AmbienteBancario::Sandbox);
            $lista[] = $item + ['esquema' => $provedor->esquemaConfiguracao()];
        }
        return $lista;
    }

    /** @return list<array<string,mixed>> */
    public function listar(): array
    {
        $lista = [];
        foreach ($this->repositorio->listarIntegracoes() as $linha) {
            $lista[] = $this->apresentarLinha($linha);
        }
        return $lista;
    }

    /** @return array<string,mixed>|null */
    public function formulario(int $id): ?array
    {
        $linha = $this->repositorio->obterIntegracao($id);
        if ($linha === null) {
            return null;
        }
        $config = $this->json($linha['configuracoes'] ?? null);
        $capacidades = $this->json($linha['capacidades'] ?? null);
        $unidadeId = (int) ($linha['unidade_id'] ?? 0);
        return [
            'id' => (int) $linha['id'],
            'nome' => (string) $linha['nome'],
            'provedor_codigo' => (string) $linha['provedor_codigo'],
            'provedor_nome' => $this->nomeProvedor((string) $linha['provedor_codigo']),
            'ambiente' => (string) $linha['ambiente'],
            'status' => (string) $linha['status'],
            'unidade_id' => $unidadeId > 0 ? $unidadeId : null,
            'tipo_conta' => (string) ($linha['tipo_conta'] ?? 'corrente'),
            'finalidade' => (string) ($linha['finalidade'] ?? ''),
            'legado' => $unidadeId > 0 ? null : $this->legado($linha),
            'agencia' => (string) ($linha['agencia'] ?? ''),
            'digito_agencia' => (string) ($linha['digito_agencia'] ?? ''),
            'numero_conta' => (string) ($linha['numero_conta'] ?? ''),
            'digito_conta' => (string) ($linha['digito_conta'] ?? ''),
            'configuracoes' => SanitizadorBancario::limpar($config),
            'capacidades' => $capacidades,
            'segredos' => $this->repositorio->propositosComSegredo($id),
        ];
    }

    /**
     * Beneficiário que a conta usa hoje: a unidade vinculada ou, em conta antiga sem vínculo,
     * o documento gravado antes desta regra.
     *
     * @return array<string,mixed>|null
     */
    public function beneficiarioDaIntegracao(int $id): ?array
    {
        $linha = $this->repositorio->obterIntegracao($id);
        if ($linha === null) {
            return null;
        }
        $unidadeId = (int) ($linha['unidade_id'] ?? 0);
        if ($unidadeId > 0 && $this->beneficiarios !== null) {
            $beneficiario = $this->beneficiarios->resolver($unidadeId);
            if ($beneficiario !== null) {
                return $this->beneficiarios->snapshot($beneficiario);
            }
        }
        $legado = $this->legado($linha);
        return $legado['documento'] === '' ? null : $legado + ['origem' => 'conta_sem_unidade', 'capturado_em' => date('c')];
    }

    /**
     * Recusa emitir para uma unidade de outra pessoa jurídica.
     */
    public function exigirCompatibilidade(int $integracaoId, int $unidadeCobranca): void
    {
        $linha = $this->exigir($integracaoId);
        $unidadeConta = (int) ($linha['unidade_id'] ?? 0);
        if ($unidadeConta <= 0 || $unidadeCobranca <= 0) {
            return;
        }
        if ($this->beneficiarios === null || !$this->beneficiarios->mesmaPessoaJuridica($unidadeConta, $unidadeCobranca)) {
            throw new BancarioException(
                'unidade_incompativel',
                'Esta conta pertence a outra unidade (outro CNPJ). Use uma conta da unidade responsável pela cobrança.'
            );
        }
    }

    /**
     * @param array<string,mixed> $post
     * @return array{id:int,uuid:string}
     */
    public function gravar(array $post, CofreBancario $cofre, string $tenantRef, ?int $atorId): array
    {
        $id = (int) ($post['id'] ?? 0);
        $atual = $id > 0 ? $this->repositorio->obterIntegracao($id) : null;
        if ($id > 0 && $atual === null) {
            throw new BancarioException('integracao_ausente', 'Integração não encontrada.');
        }

        $provedorCodigo = $atual !== null
            ? (string) $atual['provedor_codigo']
            : self::codigoDaEscolha((string) ($post['provedor_codigo'] ?? ''));
        if ($provedorCodigo === 'simulado' || !in_array($provedorCodigo, self::PROVEDORES_ESCOLA, true)) {
            throw new BancarioException('provedor_ausente', 'Escolha Banco do Brasil, Itaú ou Asaas.');
        }
        if (!$this->habilitado($provedorCodigo)) {
            throw new BancarioException('provedor_ausente', 'Esta instituição está desligada no catálogo do master. Em Master, Catálogo bancário, Disponível precisa estar Sim.');
        }
        $ambiente = $atual !== null
            ? AmbienteBancario::deTexto((string) $atual['ambiente'])
            : $this->ambiente((string) ($post['ambiente'] ?? ''));
        $this->registro->obter($provedorCodigo, $ambiente);

        if (!$this->repositorio->suportaUnidade()) {
            throw new BancarioException('migracao_pendente', 'Rode a migration 2026_12_06_bancario_contas_unidade antes de cadastrar contas.');
        }
        $unidadeId = $this->exigirUnidade((int) ($post['unidade_id'] ?? 0));
        if ($atual !== null) {
            $this->exigirTrocaDeUnidade($atual, $unidadeId, !empty($post['confirmar_divergencia']));
        }
        $nome = trim((string) ($post['nome'] ?? ''));
        if ($nome === '' || strlen($nome) > 120) {
            throw new BancarioException('nome_invalido', 'Informe o nome interno da conta.');
        }
        $tipoConta = (string) ($post['tipo_conta'] ?? 'corrente');
        if (!in_array($tipoConta, self::TIPOS_CONTA, true)) {
            throw new BancarioException('tipo_conta_invalido', 'Escolha conta corrente, poupança ou conta de pagamento.');
        }
        $agencia = trim((string) ($post['agencia'] ?? ''));
        $numeroConta = trim((string) ($post['numero_conta'] ?? ''));
        if ($agencia === '' || $numeroConta === '' || strlen($agencia) > 10 || strlen($numeroConta) > 20) {
            throw new BancarioException('conta_invalida', 'Informe agência e conta de recebimento.');
        }

        $provedor = $this->registro->obter($provedorCodigo, $ambiente);
        $esquema = $provedor->esquemaConfiguracao();
        $jaGravados = $atual !== null ? $this->repositorio->propositosComSegredo($id) : [];
        $publicos = [];
        $segredosNovos = [];
        $validacao = [];
        foreach ($esquema as $campo) {
            $chave = (string) ($campo['nome'] ?? '');
            if ($chave === '') {
                continue;
            }
            // Campos com o mesmo nome em bancos diferentes chegam agrupados pelo banco (itau[client_id]).
            $grupo = is_array($post[$provedorCodigo] ?? null) ? $post[$provedorCodigo] : [];
            $valor = trim((string) (array_key_exists($chave, $grupo) ? $grupo[$chave] : ($post[$chave] ?? '')));
            if (!empty($campo['segredo'])) {
                if ($valor === '') {
                    // Em branco mantém o segredo já gravado: conta como preenchido na validação.
                    $validacao[$chave] = in_array($chave, $jaGravados, true) ? 'gravado' : '';
                    continue;
                }
                $segredosNovos[$chave] = $valor;
                $validacao[$chave] = $valor;
                continue;
            }
            $publicos[$chave] = $valor;
            $validacao[$chave] = $valor;
        }
        $erros = $provedor->validarConfiguracao($validacao);
        if ($erros !== []) {
            throw new BancarioException('configuracao_incompleta', 'Preencha os campos obrigatórios: ' . implode(', ', $erros));
        }

        $capacidades = [
            'boleto' => !empty($post['boleto']),
            'bolepix' => !empty($post['bolepix']),
            'pix' => !empty($post['pix']),
        ];
        $conta = [
            'unidade_id' => $unidadeId,
            'provedor_codigo' => $provedorCodigo,
            'agencia' => $agencia,
            'digito_agencia' => $this->digito($post['digito_agencia'] ?? null),
            'numero_conta' => $numeroConta,
            'digito_conta' => $this->digito($post['digito_conta'] ?? null),
            'tipo_conta' => $tipoConta,
            'finalidade' => $this->textoCurto($post['finalidade'] ?? null, 120),
            'metadados' => is_string($atual['metadados'] ?? null) ? $atual['metadados'] : '{}',
        ];
        $uuid = $atual['uuid'] ?? $this->uuid();
        $integracao = [
            'uuid' => $uuid,
            'provedor_codigo' => $provedorCodigo,
            'nome' => $nome,
            'ambiente' => $ambiente->value,
            'configuracoes' => json_encode(SanitizadorBancario::limpar($publicos), JSON_UNESCAPED_UNICODE),
            'capacidades' => json_encode($capacidades),
            'criado_por' => $atorId,
        ];

        $gravado = $this->repositorio->transacao(function () use ($id, $conta, $integracao, $segredosNovos, $cofre, $tenantRef, $ambiente, $atorId) {
            if ($id > 0) {
                $this->repositorio->atualizarIntegracao($id, $conta, $integracao);
                $integracaoId = $id;
            } else {
                $integracaoId = $this->repositorio->inserirIntegracao($conta, $integracao);
            }
            if ($segredosNovos !== []) {
                $versao = $id > 0 ? ((int) ($this->repositorio->obterIntegracao($id)['versao_credencial'] ?? 1) + 1) : 1;
                $pacotes = [];
                foreach ($segredosNovos as $proposito => $valor) {
                    $aad = CofreBancario::aad($tenantRef, $integracaoId, $ambiente->value, $proposito);
                    $pacotes[$proposito] = $cofre->cifrar($valor, $aad);
                }
                $this->repositorio->gravarSegredos($integracaoId, $versao, $pacotes);
            }
            $this->repositorio->registrarLog(
                $integracaoId,
                $ambiente->value,
                $atorId === null ? 'admin' : 'admin:' . $atorId,
                'gravar_integracao',
                'ok',
                'Configuração gravada. Segredos não entram no log.'
            );
            return $integracaoId;
        });

        $this->registrarMapa((string) $uuid, $ambiente->value, $provedorCodigo, 'rascunho');
        return ['id' => (int) $gravado, 'uuid' => (string) $uuid];
    }

    /** @return array{ok:bool,mensagem:string} */
    public function testar(int $id, CofreBancario $cofre, string $tenantRef, ?int $atorId): array
    {
        $linha = $this->exigir($id);
        $this->recusarSimulado($linha);
        $ambiente = AmbienteBancario::deTexto((string) $linha['ambiente']);
        $provedor = $this->registro->obter((string) $linha['provedor_codigo'], $ambiente);
        $config = $this->json($linha['configuracoes'] ?? null);
        foreach ($this->repositorio->lerSegredos($id) as $pacote) {
            $proposito = (string) ($pacote['proposito'] ?? '');
            $aad = CofreBancario::aad($tenantRef, $id, $ambiente->value, $proposito);
            $config[$proposito] = $cofre->decifrar($pacote, $aad);
        }
        $contexto = new ContextoIntegracao(
            $tenantRef,
            $id,
            (string) $linha['uuid'],
            $ambiente,
            (int) ($linha['versao_credencial'] ?? 1),
            (string) $linha['provedor_codigo']
        );
        try {
            if ((string) $linha['provedor_codigo'] === 'banco_do_brasil' && ProvedorCobrancaBancoDoBrasil::ambienteAtendido($ambiente)) {
                $cliente = $this->oauth ?? ClienteOAuthBancoDoBrasil::padrao();
                $cliente->obterToken(
                    $ambiente,
                    $tenantRef,
                    $id,
                    (int) ($linha['versao_credencial'] ?? 1),
                    (string) ($config['client_id'] ?? ''),
                    (string) ($config['client_secret'] ?? '')
                );
                $config = [];
                $mensagem = ($ambiente === AmbienteBancario::Producao ? 'Token de produção obtido.' : 'Token de sandbox obtido.') . ' Nenhuma cobrança foi emitida.';
                $this->repositorio->atualizarStatus($id, (string) $linha['status'], 'ultimo_sucesso_em');
                $this->repositorio->registrarLog($id, $ambiente->value, $this->ator($atorId), 'testar_conexao', 'ok', $mensagem);
                return ['ok' => true, 'mensagem' => $mensagem];
            }
            if ((string) $linha['provedor_codigo'] === 'itau') {
                $itau = new \App\Modulos\Bancario\Providers\Itau\ProvedorCobrancaItau(
                    $config,
                    new \App\Modulos\Bancario\Providers\Itau\TransporteCurlItau($config['certificado'] ?? null, $config['chave_privada'] ?? null),
                    new CacheTokenRedis()
                );
                $resultado = $itau->testarConexao($contexto, $config);
                $config = [];
                $mensagem = $resultado->ok
                    ? ($ambiente === AmbienteBancario::Producao ? 'Token de produção do Itaú obtido.' : 'Token de sandbox do Itaú obtido.') . ' Nenhuma cobrança foi emitida.'
                    : 'O Itaú recusou as credenciais: ' . ($itau->ultimoErro() ?? 'sem detalhe') . ' Nenhuma cobrança foi emitida.';
                $this->repositorio->atualizarStatus($id, (string) $linha['status'], $resultado->ok ? 'ultimo_sucesso_em' : 'ultimo_erro_em');
                $this->repositorio->registrarLog($id, $ambiente->value, $this->ator($atorId), 'testar_conexao', $resultado->ok ? 'ok' : 'recusado', $mensagem);
                return ['ok' => $resultado->ok, 'mensagem' => $mensagem];
            }
            $resultado = $provedor->testarConexao($contexto, $config);
            $config = [];
            $mensagem = $resultado->ok
                ? 'Conexão simulada aceita. Nenhuma cobrança foi emitida.'
                : 'A conexão não foi aceita. Nenhuma cobrança foi emitida.';
            $this->repositorio->atualizarStatus($id, (string) $linha['status'], $resultado->ok ? 'ultimo_sucesso_em' : 'ultimo_erro_em');
            $this->repositorio->registrarLog($id, $ambiente->value, $this->ator($atorId), 'testar_conexao', $resultado->ok ? 'ok' : 'recusado', $mensagem);
            return ['ok' => $resultado->ok, 'mensagem' => $mensagem];
        } catch (BancarioException $e) {
            $config = [];
            $mensagem = SanitizadorBancario::limparTexto($e->getMessage());
            $this->repositorio->atualizarStatus($id, (string) $linha['status'], 'ultimo_erro_em');
            $this->repositorio->registrarLog($id, $ambiente->value, $this->ator($atorId), 'testar_conexao', $e->codigo, $mensagem);
            return ['ok' => false, 'mensagem' => $mensagem];
        }
    }

    public function ativar(int $id, bool $confirmouProducao, ?int $atorId): void
    {
        $linha = $this->exigir($id);
        $this->recusarSimulado($linha);
        $ambiente = AmbienteBancario::deTexto((string) $linha['ambiente']);
        $this->registro->obter((string) $linha['provedor_codigo'], $ambiente);
        if ($ambiente === AmbienteBancario::Producao && !$confirmouProducao) {
            throw new BancarioException('producao_sem_confirmacao', 'Ativar em produção exige confirmação explícita.');
        }
        if (!in_array((string) $linha['status'], ['rascunho', 'erro', 'suspenso', 'validando'], true)) {
            throw new BancarioException('status_invalido', 'Esta integração não pode ser ativada a partir do status atual.');
        }
        $unidadeId = (int) ($linha['unidade_id'] ?? 0);
        if ($unidadeId <= 0) {
            throw new BancarioException('unidade_ausente', 'Vincule a conta a uma unidade antes de ativar.');
        }
        $this->exigirBeneficiarioCompleto($unidadeId);
        $this->repositorio->atualizarStatus($id, 'ativo', 'status');
        $this->repositorio->registrarLog($id, $ambiente->value, $this->ator($atorId), 'ativar', 'ok', 'Integração ativada. Nenhuma cobrança foi emitida.');
        $this->registrarMapa((string) $linha['uuid'], $ambiente->value, (string) $linha['provedor_codigo'], 'ativo');
    }

    public function suspender(int $id, ?int $atorId): void
    {
        $linha = $this->exigir($id);
        $this->recusarSimulado($linha);
        $this->repositorio->atualizarStatus($id, 'suspenso', 'status');
        $this->repositorio->registrarLog($id, (string) $linha['ambiente'], $this->ator($atorId), 'suspender', 'ok', 'Integração suspensa.');
        $this->registrarMapa((string) $linha['uuid'], (string) $linha['ambiente'], (string) $linha['provedor_codigo'], 'suspenso');
    }

    /**
     * Liga uma conta antiga, cadastrada antes da regra de unidade, a uma unidade existente.
     * Se o CNPJ gravado na conta for de outra unidade, só segue com confirmação explícita.
     */
    public function vincularUnidade(int $id, int $unidadeId, bool $confirmouDivergencia, ?int $atorId): void
    {
        if (!$this->repositorio->suportaUnidade()) {
            throw new BancarioException('migracao_pendente', 'Rode a migration 2026_12_06_bancario_contas_unidade antes de vincular contas.');
        }
        $linha = $this->exigir($id);
        $this->recusarSimulado($linha);
        if ((int) ($linha['unidade_id'] ?? 0) > 0) {
            throw new BancarioException('ja_vinculada', 'Esta conta já tem unidade. Para trocar, edite a conta.');
        }
        $unidadeId = $this->exigirUnidade($unidadeId);
        $this->exigirTrocaDeUnidade($linha, $unidadeId, $confirmouDivergencia);
        $this->repositorio->vincularUnidade($id, $unidadeId);
        $this->repositorio->registrarLog(
            $id,
            (string) $linha['ambiente'],
            $this->ator($atorId),
            'vincular_unidade',
            'ok',
            'Conta vinculada à unidade ' . $unidadeId . '. Cobranças já emitidas não mudam.'
        );
    }

    /**
     * Regras para mudar o beneficiário de uma conta existente:
     * conta antiga com CNPJ diferente pede confirmação; conta ativa ou com rotas não troca de pessoa jurídica;
     * conta ativa só fica numa unidade com cadastro completo.
     *
     * @param array<string,mixed> $linha
     */
    private function exigirTrocaDeUnidade(array $linha, int $unidadeNova, bool $confirmouDivergencia): void
    {
        $unidadeAtual = (int) ($linha['unidade_id'] ?? 0);
        if ($unidadeAtual === $unidadeNova) {
            return;
        }
        $documentoNovo = (string) ($this->beneficiarios?->resolver($unidadeNova)['documento'] ?? '');
        if ($unidadeAtual <= 0) {
            $documentoConta = BeneficiarioUnidadeService::documento($linha['documento_beneficiario'] ?? '');
            if ($documentoConta !== '' && $documentoConta !== $documentoNovo && !$confirmouDivergencia) {
                throw new BancarioException(
                    'vinculo_divergente',
                    'O CNPJ gravado nesta conta é diferente do CNPJ da unidade escolhida. Marque a confirmação para vincular mesmo assim.'
                );
            }
        } elseif ($this->beneficiarios === null || !$this->beneficiarios->mesmaPessoaJuridica($unidadeAtual, $unidadeNova)) {
            if ((string) ($linha['status'] ?? '') === 'ativo') {
                throw new BancarioException(
                    'troca_pj_conta_ativa',
                    'A unidade escolhida tem outro CNPJ. Suspenda a conta antes de trocar o beneficiário.'
                );
            }
            foreach ($this->repositorio->listarRotas() as $rota) {
                if ((int) ($rota['integracao_id'] ?? 0) === (int) $linha['id']) {
                    throw new BancarioException(
                        'troca_pj_com_rotas',
                        'Há rotas de recebimento apontando para esta conta. Remova as rotas antes de trocar para uma unidade de outro CNPJ.'
                    );
                }
            }
        }
        if ((string) ($linha['status'] ?? '') === 'ativo') {
            $this->exigirBeneficiarioCompleto($unidadeNova);
        }
    }

    /**
     * Cards da central: uma instituição por card, com contas contadas pelo filtro de unidade.
     *
     * @param list<array<string,mixed>> $contas saída de listar()
     * @param array<string,int> $carteirasCnab contagem de carteiras CNAB por código de instituição
     * @return list<array<string,mixed>>
     */
    public function central(array $contas, ?int $unidadeFiltro, array $carteirasCnab = []): array
    {
        $cards = [];
        foreach (CatalogoInstituicoes::paraEscola() as $item) {
            $codigo = $item['codigo'];
            $daInstituicao = array_values(array_filter(
                $contas,
                static fn (array $c): bool => $c['provedor_codigo'] === $codigo
                    && ($unidadeFiltro === null || (int) ($c['unidade_id'] ?? 0) === $unidadeFiltro)
            ));
            $ativas = count(array_filter($daInstituicao, static fn (array $c): bool => $c['status'] === 'ativo'));
            $api = $daInstituicao === [] ? 'nao_configurada' : ($ativas > 0 ? 'conectada' : 'configurada');
            $cnab = $carteirasCnab[$codigo] ?? null;
            $suportada = (bool) $item['suportada'];
            $cards[] = [
                'codigo' => $codigo,
                'nome' => $item['nome'],
                'codigo_compe' => $item['codigo_compe'] ?? '',
                'logo' => $item['logo'],
                'suportada' => $suportada,
                'habilitado' => $suportada && $this->habilitado($codigo),
                'contas' => count($daInstituicao),
                'ativas' => $ativas,
                'unidades' => count(array_unique(array_map(static fn (array $c): int => (int) ($c['unidade_id'] ?? 0), $daInstituicao))),
                // Sem adaptador, API e CNAB ficam desabilitadas mesmo que exista conta cadastrada por engano.
                'api' => $suportada ? $api : 'indisponivel',
                'cnab' => !$suportada ? 'indisponivel' : ($cnab === null ? 'nao_disponivel' : ($cnab > 0 ? 'habilitado' : 'disponivel')),
            ];
        }
        return $cards;
    }

    /**
     * Contas agrupadas pela unidade. Contas antigas sem unidade ficam no grupo "sem unidade".
     *
     * @param list<array<string,mixed>> $contas saída de listar()
     * @return list<array{unidade_id:int|null,nome:string,contas:list<array<string,mixed>>}>
     */
    public function agruparPorUnidade(array $contas): array
    {
        $nomes = [];
        foreach ($this->unidades() as $unidade) {
            $nomes[(int) $unidade['unidade_id']] = (string) $unidade['nome_fantasia'];
        }
        $grupos = [];
        foreach ($contas as $conta) {
            $unidadeId = (int) ($conta['unidade_id'] ?? 0);
            $chave = $unidadeId > 0 ? $unidadeId : 0;
            if (!isset($grupos[$chave])) {
                $grupos[$chave] = [
                    'unidade_id' => $unidadeId > 0 ? $unidadeId : null,
                    'nome' => $unidadeId > 0 ? ($nomes[$unidadeId] ?? (string) ($conta['unidade_nome'] ?? 'Unidade ' . $unidadeId)) : 'Sem unidade vinculada',
                    'contas' => [],
                ];
            }
            $grupos[$chave]['contas'][] = $conta;
        }
        uasort($grupos, static fn (array $a, array $b): int => [$a['unidade_id'] === null, $a['nome']] <=> [$b['unidade_id'] === null, $b['nome']]);
        return array_values($grupos);
    }

    /**
     * Desativa ou reativa uma rota. Rota inativa deixa de ser escolhida na emissão; boletos já emitidos não mudam.
     */
    public function definirRotaAtiva(int $id, bool $ativo, ?int $atorId): void
    {
        $rota = $this->repositorio->definirRotaAtiva($id, $ativo);
        if ($rota === null) {
            throw new BancarioException('rota_nao_encontrada', 'Rota não encontrada.');
        }
        $this->repositorio->registrarLog(
            (int) $rota['integracao_id'],
            (string) $rota['ambiente'],
            $this->ator($atorId),
            $ativo ? 'reativar_rota' : 'desativar_rota',
            'ok',
            'Rota ' . $id . ' (' . ($rota['finalidade'] ?? '') . ') ' . ($ativo ? 'reativada.' : 'desativada.')
        );
    }

    /** @param array<string,mixed> $post */
    public function salvarRota(array $post, ?int $atorId): int
    {
        if (!$this->repositorio->suportaUnidade()) {
            throw new BancarioException('migracao_pendente', 'Rode a migration 2026_12_06_bancario_contas_unidade antes de criar rotas.');
        }
        $finalidade = (string) ($post['finalidade'] ?? '');
        if (!in_array($finalidade, ['mensalidade', 'educashop', 'avulsa'], true)) {
            throw new BancarioException('finalidade_invalida', 'Escolha mensalidade, EducaShop ou avulsa.');
        }
        $modalidade = (string) ($post['modalidade'] ?? '');
        if (!in_array($modalidade, ['boleto', 'bolepix', 'pix'], true)) {
            throw new BancarioException('modalidade_invalida', 'Escolha boleto, BolePix ou Pix.');
        }
        $ambiente = $this->ambiente((string) ($post['ambiente'] ?? ''));
        $integracao = $this->exigir((int) ($post['integracao_id'] ?? 0));
        $this->recusarSimulado($integracao);
        if ((string) $integracao['ambiente'] !== $ambiente->value) {
            throw new BancarioException('ambiente_divergente', 'A rota precisa usar o mesmo ambiente da integração.');
        }
        $prioridade = (int) ($post['prioridade'] ?? 100);
        if ($prioridade < 1 || $prioridade > 9999) {
            throw new BancarioException('prioridade_invalida', 'A prioridade fica entre 1 e 9999.');
        }
        // "todas": rota padrão da escola, usada quando a parcela não tem unidade ou a unidade não tem rota própria.
        // A conta continua presa à sua unidade: o roteador só usa a rota para parcela da mesma pessoa jurídica.
        $todas = (string) ($post['unidade_id'] ?? '') === 'todas';
        $unidadeId = $todas ? null : $this->exigirUnidade((int) ($post['unidade_id'] ?? 0));
        if ((int) ($integracao['unidade_id'] ?? 0) <= 0) {
            throw new BancarioException('unidade_ausente', 'Vincule a conta a uma unidade antes de usá-la em uma rota.');
        }
        if ($unidadeId !== null) {
            $this->exigirCompatibilidade((int) $integracao['id'], $unidadeId);
        }
        $vigencia = $this->data((string) ($post['vigencia_inicio'] ?? ''));
        $id = $this->repositorio->salvarRota([
            'finalidade' => $finalidade,
            'categoria' => $this->textoCurto($post['categoria'] ?? null, 40),
            'unidade_id' => $unidadeId,
            'modalidade' => $modalidade,
            'ambiente' => $ambiente->value,
            'integracao_id' => (int) $integracao['id'],
            'prioridade' => $prioridade,
            'vigencia_inicio' => $vigencia,
        ]);
        $this->repositorio->registrarLog((int) $integracao['id'], $ambiente->value, $this->ator($atorId), 'salvar_rota', 'ok', 'Rota ' . $finalidade . ' gravada.');
        return $id;
    }

    /** @param array<string,mixed> $post */
    public function salvarPerfil(array $post, ?int $atorId): int
    {
        $nome = trim((string) ($post['nome'] ?? ''));
        if ($nome === '' || strlen($nome) > 120) {
            throw new BancarioException('nome_invalido', 'Informe o nome do perfil de cobrança.');
        }
        $descontoTipo = (string) ($post['desconto_tipo'] ?? 'nenhum');
        if (!in_array($descontoTipo, ['nenhum', 'fixo', 'percentual'], true)) {
            throw new BancarioException('desconto_invalido', 'Tipo de desconto inválido.');
        }
        $estrategia = (string) ($post['estrategia_emissao'] ?? 'sob_demanda');
        if (!in_array($estrategia, ['sob_demanda', 'mensal', 'antecipada', 'manual', 'lote'], true)) {
            throw new BancarioException('estrategia_invalida', 'Estratégia de emissão inválida.');
        }
        $id = $this->repositorio->salvarPerfil([
            'nome' => $nome,
            'desconto_tipo' => $descontoTipo,
            'desconto_valor' => DinheiroBancario::normalizar($this->decimal((string) ($post['desconto_valor'] ?? '0.00'))),
            'multa_percentual' => DinheiroBancario::normalizar($this->decimal((string) ($post['multa_percentual'] ?? '0.00'))),
            'juros_percentual_mes' => DinheiroBancario::normalizar($this->decimal((string) ($post['juros_percentual_mes'] ?? '0.00'))),
            'estrategia_emissao' => $estrategia,
            'vigencia_inicio' => $this->data((string) ($post['vigencia_inicio'] ?? '')),
        ]);
        $this->repositorio->registrarLog(null, null, $this->ator($atorId), 'salvar_perfil', 'ok', 'Perfil de cobrança gravado.');
        return $id;
    }

    /** @return list<array<string,mixed>> */
    public function rotas(): array
    {
        return $this->repositorio->listarRotas();
    }

    /** @return list<array<string,mixed>> */
    public function perfis(): array
    {
        return $this->repositorio->listarPerfis();
    }

    /** @return list<array<string,mixed>> */
    public function logs(): array
    {
        $lista = [];
        foreach ($this->repositorio->listarLogs(50) as $linha) {
            $linha['detalhe'] = SanitizadorBancario::limparTexto((string) ($linha['detalhe'] ?? ''));
            $lista[] = $linha;
        }
        return $lista;
    }

    /** @param array<string,mixed> $linha @return array<string,mixed> */
    private function apresentarLinha(array $linha): array
    {
        $unidadeId = (int) ($linha['unidade_id'] ?? 0);
        $sugestoes = [];
        if ($unidadeId <= 0 && $this->beneficiarios !== null) {
            $sugestoes = $this->beneficiarios->unidadesPorDocumento((string) ($linha['documento_beneficiario'] ?? ''));
        }
        return [
            'unidade_id' => $unidadeId > 0 ? $unidadeId : null,
            'sugestoes_unidade' => $sugestoes,
            'tipo_conta' => (string) ($linha['tipo_conta'] ?? 'corrente'),
            'finalidade' => (string) ($linha['finalidade'] ?? ''),
            'id' => (int) $linha['id'],
            'uuid' => (string) $linha['uuid'],
            'nome' => (string) $linha['nome'],
            'provedor_codigo' => (string) $linha['provedor_codigo'],
            'provedor_nome' => $this->nomeProvedor((string) $linha['provedor_codigo']),
            'ambiente' => (string) $linha['ambiente'],
            'status' => (string) $linha['status'],
            'agencia' => $this->mascarar((string) ($linha['agencia'] ?? '')),
            'numero_conta' => $this->mascarar((string) ($linha['numero_conta'] ?? '')),
            'documento' => (string) ($linha['documento_beneficiario'] ?? ''),
            'ultima_conexao_em' => $linha['ultima_conexao_em'] ?? null,
            'ultimo_sucesso_em' => $linha['ultimo_sucesso_em'] ?? null,
            'ultimo_erro_em' => $linha['ultimo_erro_em'] ?? null,
        ];
    }

    private function exigirUnidade(int $unidadeId): int
    {
        if ($unidadeId <= 0) {
            throw new BancarioException('unidade_ausente', 'Escolha a unidade da escola dona desta conta.');
        }
        foreach ($this->unidades() as $unidade) {
            if ((int) $unidade['unidade_id'] === $unidadeId) {
                return $unidadeId;
            }
        }
        throw new BancarioException('unidade_ausente', 'Unidade não encontrada ou inativa no cadastro de unidades.');
    }

    private function exigirBeneficiarioCompleto(int $unidadeId): void
    {
        if ($this->beneficiarios === null) {
            throw new BancarioException('unidade_ausente', 'Cadastro de unidades indisponível.');
        }
        try {
            $this->beneficiarios->exigirCompleto($unidadeId);
        } catch (\DomainException $e) {
            throw new BancarioException('beneficiario_incompleto', $e->getMessage());
        }
    }

    /** @param array<string,mixed> $linha @return array{documento:string,razao_social:string} */
    private function legado(array $linha): array
    {
        $meta = $this->json($linha['metadados'] ?? null);
        return [
            'documento' => BeneficiarioUnidadeService::documento($linha['documento_beneficiario'] ?? ''),
            'razao_social' => trim((string) ($meta['razao_social'] ?? '')),
        ];
    }

    /** @return array<string,mixed> */
    private function exigir(int $id): array
    {
        $linha = $this->repositorio->obterIntegracao($id);
        if ($linha === null) {
            throw new BancarioException('integracao_ausente', 'Integração não encontrada.');
        }
        return $linha;
    }

    public static function codigoDaEscolha(string $escolha): string
    {
        $escolha = mb_strtolower(trim($escolha));
        return match ($escolha) {
            'banco_do_brasil', 'banco do brasil' => 'banco_do_brasil',
            'asaas' => 'asaas',
            'itau', 'itaú' => 'itau',
            default => $escolha,
        };
    }

    private function habilitado(string $codigo): bool
    {
        if (!in_array($codigo, self::PROVEDORES_ESCOLA, true)) {
            return false;
        }
        if ($this->master instanceof PDO) {
            try {
                $st = $this->master->prepare('SELECT habilitado FROM bancario_provedores WHERE codigo = :codigo LIMIT 1');
                $st->execute(['codigo' => $codigo]);
                $row = $st->fetch(PDO::FETCH_ASSOC);
                if (!is_array($row) || !array_key_exists('habilitado', $row)) {
                    return true;
                }
                return (int) $row['habilitado'] === 1;
            } catch (\Throwable $e) {
                error_log('[bancario] catálogo master indisponível: ' . $e->getMessage());
                return true;
            }
        }
        return true;
    }

    /** @param array<string,mixed> $linha */
    private function recusarSimulado(array $linha): void
    {
        if ((string) ($linha['provedor_codigo'] ?? '') === 'simulado') {
            throw new BancarioException('provedor_ausente', 'O provedor simulado não faz parte da escolha da escola.');
        }
    }

    private function registrarMapa(string $uuid, string $ambiente, string $provedor, string $saude): void
    {
        if (!$this->master instanceof PDO || !defined('TENANT_ID') || (int) TENANT_ID <= 0) {
            return;
        }
        try {
            $st = $this->master->prepare(
                'INSERT INTO bancario_mapa_integracoes (uuid, escola_id, ambiente, provedor_codigo, status_saude)
                 VALUES (:uuid, :escola, :ambiente, :provedor, :saude)
                 ON DUPLICATE KEY UPDATE ambiente = VALUES(ambiente), provedor_codigo = VALUES(provedor_codigo), status_saude = VALUES(status_saude)'
            );
            $st->bindValue(':uuid', $uuid);
            $st->bindValue(':escola', (int) TENANT_ID, PDO::PARAM_INT);
            $st->bindValue(':ambiente', $ambiente);
            $st->bindValue(':provedor', $provedor);
            $st->bindValue(':saude', $saude);
            $st->execute();
        } catch (\Throwable $e) {
            $this->repositorio->registrarLog(null, $ambiente, 'sistema', 'mapa_master', 'pendente', 'Mapa do master não atualizado.');
        }
    }

    private function ambiente(string $valor): AmbienteBancario
    {
        try {
            return AmbienteBancario::deTexto($valor);
        } catch (\InvalidArgumentException $e) {
            throw new BancarioException('ambiente_invalido', 'Escolha sandbox, homologação ou produção.');
        }
    }

    private function nomeProvedor(string $codigo): string
    {
        try {
            return CatalogoInstituicoes::nome($codigo);
        } catch (BancarioException $e) {
            return $codigo;
        }
    }

    /** @return array<string,mixed> */
    private function json(mixed $valor): array
    {
        if (is_array($valor)) {
            return $valor;
        }
        if (!is_string($valor) || $valor === '') {
            return [];
        }
        $decodificado = json_decode($valor, true);
        return is_array($decodificado) ? $decodificado : [];
    }

    private function digito(mixed $valor): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        return substr($texto, 0, 2);
    }

    private function textoCurto(mixed $valor, int $maximo): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        return substr($texto, 0, $maximo);
    }

    private function data(string $valor): string
    {
        $data = \DateTimeImmutable::createFromFormat('Y-m-d', $valor);
        if ($data === false || $data->format('Y-m-d') !== $valor) {
            throw new BancarioException('data_invalida', 'Informe a vigência no formato AAAA-MM-DD.');
        }
        return $valor;
    }

    private function decimal(string $valor): string
    {
        $valor = trim(str_replace(' ', '', $valor));
        if ($valor === '') {
            $valor = '0';
        }
        if (str_contains($valor, ',')) {
            $valor = str_replace('.', '', $valor);
            $valor = str_replace(',', '.', $valor);
        }
        if (preg_match('/^\d+$/', $valor)) {
            $valor .= '.00';
        } elseif (preg_match('/^\d+\.\d$/', $valor)) {
            $valor .= '0';
        }
        return $valor;
    }

    private function mascarar(string $numero): string
    {
        $numero = trim($numero);
        if ($numero === '') {
            return '';
        }
        return '****' . substr($numero, -4);
    }

    private function ator(?int $atorId): string
    {
        return $atorId === null ? 'admin' : 'admin:' . $atorId;
    }

    private function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
