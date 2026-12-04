<?php

namespace App\Modulos\Bancario\Servicos;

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
 */
final class ServicoConfiguracaoBancaria
{
    public function __construct(
        private readonly ConfiguracaoBancariaRepositorio $repositorio,
        private readonly RegistroProvedores $registro,
        private readonly ?PDO $master = null,
        private readonly ?ClienteOAuthBancoDoBrasil $oauth = null
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function instituicoesNaTela(): array
    {
        $lista = [];
        foreach (CatalogoInstituicoes::paraEscola() as $item) {
            if (!$this->habilitado($item['codigo'])) {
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
        $meta = $this->json($linha['metadados'] ?? null);
        return [
            'id' => (int) $linha['id'],
            'nome' => (string) $linha['nome'],
            'provedor_codigo' => (string) $linha['provedor_codigo'],
            'provedor_nome' => $this->nomeProvedor((string) $linha['provedor_codigo']),
            'ambiente' => (string) $linha['ambiente'],
            'status' => (string) $linha['status'],
            'documento' => (string) ($linha['documento_beneficiario'] ?? ''),
            'razao_social' => (string) ($linha['razao_social'] ?? ($meta['razao_social'] ?? '')),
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
        if ($provedorCodigo === 'simulado' || !in_array($provedorCodigo, ['banco_do_brasil', 'asaas'], true)) {
            throw new BancarioException('provedor_ausente', 'Escolha Banco do Brasil ou Asaas.');
        }
        if (!$this->habilitado($provedorCodigo)) {
            throw new BancarioException('provedor_ausente', 'Esta instituição está desligada no catálogo do master. Em Master, Catálogo bancário, Disponível precisa estar Sim.');
        }
        $ambiente = $atual !== null
            ? AmbienteBancario::deTexto((string) $atual['ambiente'])
            : $this->ambiente((string) ($post['ambiente'] ?? ''));
        $this->registro->obter($provedorCodigo, $ambiente);

        $nome = trim((string) ($post['nome'] ?? ''));
        if ($nome === '' || strlen($nome) > 120) {
            throw new BancarioException('nome_invalido', 'Informe o nome da integração.');
        }
        $documento = preg_replace('/\D+/', '', (string) ($post['documento'] ?? '')) ?? '';
        if (!in_array(strlen($documento), [11, 14], true)) {
            throw new BancarioException('documento_invalido', 'Informe o CPF ou CNPJ do beneficiário.');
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
            $valor = trim((string) ($post[$chave] ?? ''));
            if (!empty($campo['segredo'])) {
                if ($valor === '') {
                    if (!in_array($chave, $jaGravados, true) && !empty($campo['obrigatorio'])) {
                        $validacao[$chave] = '';
                    }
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
            'provedor_codigo' => $provedorCodigo,
            'documento_beneficiario' => $documento,
            'agencia' => $agencia,
            'digito_agencia' => $this->digito($post['digito_agencia'] ?? null),
            'numero_conta' => $numeroConta,
            'digito_conta' => $this->digito($post['digito_conta'] ?? null),
            'metadados' => json_encode(['razao_social' => trim((string) ($post['razao_social'] ?? ''))], JSON_UNESCAPED_UNICODE),
            'razao_social' => trim((string) ($post['razao_social'] ?? '')),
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
            if ((string) $linha['provedor_codigo'] === 'banco_do_brasil' && $ambiente === AmbienteBancario::Sandbox) {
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
                $mensagem = 'Token de sandbox obtido. Nenhuma cobrança foi emitida.';
                $this->repositorio->atualizarStatus($id, (string) $linha['status'], 'ultimo_sucesso_em');
                $this->repositorio->registrarLog($id, $ambiente->value, $this->ator($atorId), 'testar_conexao', 'ok', $mensagem);
                return ['ok' => true, 'mensagem' => $mensagem];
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

    /** @param array<string,mixed> $post */
    public function salvarRota(array $post, ?int $atorId): int
    {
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
        $vigencia = $this->data((string) ($post['vigencia_inicio'] ?? ''));
        $id = $this->repositorio->salvarRota([
            'finalidade' => $finalidade,
            'categoria' => $this->textoCurto($post['categoria'] ?? null, 40),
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
        return [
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
            default => $escolha,
        };
    }

    private function habilitado(string $codigo): bool
    {
        if (!in_array($codigo, ['banco_do_brasil', 'asaas'], true)) {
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
