<?php

namespace App\Modulos\Bancario\Servicos;

use App\Dominio\Escola\Services\BeneficiarioUnidadeService;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PagadorBoleto;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\ConfiguracaoPdo;
use App\Modulos\Bancario\Repositorios\NucleoPdo;
use App\Modulos\Bancario\Repositorios\NucleoWebhookPdo;

/**
 * Emissão avulsa no sandbox, a partir do painel. Não quita parcela nem pedido.
 */
final class TesteSandboxService
{
    /**
     * @param array<string,mixed> $post
     * @return array{pedido:PedidoEmissao,pagador:PagadorBoleto,integracao_id:int}
     */
    public static function interpretar(array $post): array
    {
        $integracaoId = (int) ($post['integracao_id'] ?? 0);
        if ($integracaoId <= 0) {
            throw new BancarioException('configuracao_incompleta', 'Escolha a integração de sandbox.');
        }
        $metodo = (string) ($post['metodo'] ?? '');
        if (!in_array($metodo, ['boleto', 'bolepix'], true)) {
            throw new BancarioException('operacao_nao_suportada', 'Escolha boleto ou BolePix.');
        }
        $valor = self::dinheiro((string) ($post['valor_original'] ?? ''));
        $descontoBruto = trim((string) ($post['valor_desconto'] ?? ''));
        $desconto = self::dinheiro($descontoBruto === '' ? '0.00' : $descontoBruto);
        if (DinheiroBancario::centavos($desconto) > DinheiroBancario::centavos($valor)) {
            throw new BancarioException('regra_invalida', 'O desconto não pode passar do valor original.');
        }
        $vencimento = (string) ($post['data_vencimento'] ?? '');
        $data = \DateTimeImmutable::createFromFormat('!Y-m-d', $vencimento);
        if ($data === false || $data->format('Y-m-d') !== $vencimento) {
            throw new BancarioException('data_invalida', 'Informe o vencimento.');
        }
        $tipo = (int) ($post['tipo_inscricao'] ?? 0);
        $inscricao = preg_replace('/\D+/', '', (string) ($post['numero_inscricao'] ?? '')) ?? '';
        if ($tipo === 1 && strlen($inscricao) !== 11) {
            throw new BancarioException('pagador_invalido', 'CPF do pagador precisa ter 11 dígitos.');
        }
        if ($tipo === 2 && strlen($inscricao) !== 14) {
            throw new BancarioException('pagador_invalido', 'CNPJ do pagador precisa ter 14 dígitos.');
        }
        if (!in_array($tipo, [1, 2], true)) {
            throw new BancarioException('pagador_invalido', 'Informe se o pagador é CPF ou CNPJ.');
        }
        $nome = trim((string) ($post['nome_pagador'] ?? ''));
        $referencia = (int) ($post['referencia'] ?? 0);
        if ($referencia <= 0) {
            $referencia = random_int(1500000000, 2000000000);
        }
        return [
            'integracao_id' => $integracaoId,
            'pagador' => new PagadorBoleto($tipo, $inscricao, $nome === '' ? null : $nome),
            'pedido' => new PedidoEmissao(
                'cobranca',
                $referencia,
                1,
                $metodo,
                $valor,
                $desconto,
                '0.00',
                '0.00',
                $vencimento,
                'teste_sandbox',
                $metodo
            ),
        ];
    }

    /**
     * @param array<string,mixed> $post
     * @return array{situacao:string,titulo:array<string,mixed>}
     */
    public function emitir(array $post, \PDO $pdo, string $tenantRef): array
    {
        $interpretado = self::interpretar($post);
        $contexto = $this->contexto($pdo, $interpretado['integracao_id'], $tenantRef);
        $provedor = $this->provedor($pdo, $interpretado['integracao_id'], $tenantRef)->comPagador($interpretado['pagador']);
        $nucleo = new NucleoPdo($pdo);
        $pedido = $interpretado['pedido'];
        $beneficiario = $this->configuracao($pdo)->beneficiarioDaIntegracao($interpretado['integracao_id']);
        if ($beneficiario !== null) {
            $pedido = $pedido->comBeneficiario($beneficiario);
        }
        $resultado = (new EmissaoBoletoSandbox())->emitir($nucleo, $provedor, $contexto, $pedido);
        $titulo = $nucleo->titulo((int) $resultado->tituloId);
        if ($titulo === null) {
            throw new BancarioException('operacao_ausente', 'O sandbox não devolveu o título.');
        }
        (new ConfiguracaoPdo($pdo))->registrarLog(
            $interpretado['integracao_id'],
            'sandbox',
            'admin',
            'emitir_sandbox',
            $resultado->situacao,
            $provedor->ultimoErro() !== null
                ? 'Banco recusou: ' . $provedor->ultimoErro()
                : 'Registro de sandbox. Nenhuma mensalidade foi quitada.'
        );
        return ['situacao' => $resultado->situacao, 'titulo' => $titulo, 'motivo' => $provedor->ultimoErro()];
    }

    /** @return array<string,mixed> */
    public function consultar(int $tituloId, \PDO $pdo, string $tenantRef): array
    {
        $nucleo = new NucleoPdo($pdo);
        $titulo = $nucleo->titulo($tituloId);
        if ($titulo === null || (string) $titulo['ambiente'] !== 'sandbox') {
            throw new BancarioException('operacao_ausente', 'Título de sandbox não encontrado.');
        }
        $contexto = $this->contexto($pdo, (int) $titulo['integracao_id'], $tenantRef);
        $provedor = $this->provedor($pdo, (int) $titulo['integracao_id'], $tenantRef);
        $pedido = new PedidoEmissao(
            (string) $titulo['origem_tipo'],
            (int) $titulo['origem_id'],
            (int) $titulo['versao'],
            (string) $titulo['metodo'],
            DinheiroBancario::normalizar((string) $titulo['valor_original']),
            DinheiroBancario::normalizar((string) $titulo['valor_desconto']),
            DinheiroBancario::normalizar((string) $titulo['valor_multa']),
            DinheiroBancario::normalizar((string) $titulo['valor_juros']),
            substr((string) $titulo['data_vencimento'], 0, 10),
            'teste_sandbox',
            (string) $titulo['metodo']
        );
        // Registro sem resposta: a consulta completa traz linha digitável, código de barras e Pix.
        if (in_array((string) $titulo['status'], ['pendente', 'processando', 'desconhecido'], true) || empty($titulo['linha_digitavel'])) {
            (new EmissaoBoletoSandbox())->consultar($nucleo, $provedor, $contexto, $pedido);
        }
        $conciliacao = new NucleoWebhookPdo($pdo);
        $atual = $conciliacao->titulo($tituloId);
        if ($atual === null) {
            throw new BancarioException('operacao_ausente', 'Título de sandbox não encontrado.');
        }
        $resultado = (new AtualizadorTituloBancario($conciliacao, new LiquidacaoParcelaFinanceira()))->atualizar($contexto, $atual, $provedor);
        $final = $nucleo->titulo($tituloId) ?? $atual;
        $final['situacao_atualizacao'] = $resultado->situacao;
        $final['motivo'] = $resultado->situacao === 'sem_resposta' ? ($provedor->ultimoErro() ?? $resultado->codigoErro) : null;
        return $final;
    }

    /** @return array<string,mixed> */
    public function tituloSandbox(int $tituloId, \PDO $pdo): ?array
    {
        $titulo = (new NucleoPdo($pdo))->titulo($tituloId);
        if ($titulo === null || (string) $titulo['ambiente'] !== 'sandbox') {
            return null;
        }
        return $titulo;
    }

    private function contexto(\PDO $pdo, int $integracaoId, string $tenantRef): ContextoIntegracao
    {
        $linha = (new ConfiguracaoPdo($pdo))->obterIntegracao($integracaoId);
        if ($linha === null || (string) $linha['provedor_codigo'] !== 'banco_do_brasil' || (string) $linha['ambiente'] !== 'sandbox') {
            throw new BancarioException('oauth_apenas_sandbox', 'Este teste só registra na integração sandbox do Banco do Brasil.');
        }
        if ((string) $linha['status'] === 'suspenso') {
            throw new BancarioException('configuracao_incompleta', 'A integração está suspensa.');
        }
        return new ContextoIntegracao(
            $tenantRef,
            $integracaoId,
            (string) $linha['uuid'],
            AmbienteBancario::Sandbox,
            (int) ($linha['versao_credencial'] ?? 1),
            'banco_do_brasil'
        );
    }

    private function configuracao(\PDO $pdo): ServicoConfiguracaoBancaria
    {
        return new ServicoConfiguracaoBancaria(
            new ConfiguracaoPdo($pdo),
            \App\Modulos\Bancario\Catalogo\CatalogoInstituicoes::registro(),
            null,
            null,
            new BeneficiarioUnidadeService($pdo)
        );
    }

    private function provedor(\PDO $pdo, int $integracaoId, string $tenantRef): ProvedorCobrancaBancoDoBrasil
    {
        $provedor = (new MontadorProvedorCobrancaSandbox())->montar($pdo, $integracaoId, $tenantRef);
        if (!$provedor instanceof ProvedorCobrancaBancoDoBrasil) {
            throw new BancarioException('configuracao_incompleta', 'A integração sandbox não está pronta para registrar.');
        }
        return $provedor;
    }

    private static function dinheiro(string $valor): string
    {
        $valor = str_replace(',', '.', trim($valor));
        if (preg_match('/^\d{1,13}$/', $valor)) {
            $valor .= '.00';
        } elseif (preg_match('/^\d{1,13}\.\d$/', $valor)) {
            $valor .= '0';
        }
        return DinheiroBancario::normalizar($valor);
    }
}
