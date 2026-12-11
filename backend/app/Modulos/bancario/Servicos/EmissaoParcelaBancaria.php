<?php

namespace App\Modulos\Bancario\Servicos;

use App\Dominio\Escola\Services\BeneficiarioUnidadeService;
use App\Modulos\Bancario\Catalogo\CatalogoInstituicoes;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PagadorBoleto;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoOperacao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Repositorios\ConfiguracaoPdo;
use App\Modulos\Bancario\Repositorios\NucleoPdo;
use App\Modulos\Bancario\Repositorios\NucleoWebhookPdo;
use App\Modulos\Cnab\Bb\Services\CnabBeneficiarioService;
use App\Modulos\Cnab\Bb\Services\CnabTituloService;
use App\Modulos\Financeiro\Services\NossoNumeroConvenio;

/**
 * Boleto da parcela pela API do banco: o único caminho de emissão e de atualização.
 *
 * - Dados da parcela, pagador, endereço e encargos: CnabTituloService::dadosCobranca (os mesmos do CNAB).
 * - Integração: a rota de mensalidade da escola (Financeiro › Bancário › Rotas). Produção primeiro;
 *   sem rota de produção, usa a de teste e o boleto sai marcado como teste (não pagável).
 * - Atualizar: AtualizadorTituloBancario; em produção a parcela é quitada por BaixaParcelaService.
 */
final class EmissaoParcelaBancaria
{
    /** @var (\Closure(int,string):?ProvedorCobrancaBancoDoBrasil) */
    private \Closure $provedorDe;

    /** @var (\Closure(int):array<string,mixed>) */
    private \Closure $dadosDe;

    /** @var (\Closure(int):?array<string,mixed>) */
    private \Closure $beneficiarioDe;

    private \Closure $unidadesDe;

    public function __construct(
        private readonly \PDO $pdo,
        private readonly string $tenantRef,
        ?\Closure $provedorDe = null,
        ?\Closure $dadosDe = null,
        ?\Closure $beneficiarioDe = null,
        ?\Closure $unidadesDe = null
    ) {
        $this->unidadesDe = $unidadesDe ?? static function (int $parcelaId): array {
            try {
                return (new CnabBeneficiarioService())->unidadesDaParcela($parcelaId);
            } catch (\Throwable $e) {
                return [];
            }
        };
        $this->beneficiarioDe = $beneficiarioDe ?? fn (int $integracaoId): ?array => $this->configuracao()->beneficiarioDaIntegracao($integracaoId);
        $this->provedorDe = $provedorDe
            ?? fn (int $integracaoId, string $tenant): ?ProvedorCobrancaBancoDoBrasil => (new MontadorProvedorCobrancaSandbox())->montar($this->pdo, $integracaoId, $tenant);
        $this->dadosDe = $dadosDe ?? static fn (int $parcelaId): array => (new CnabTituloService())->dadosCobranca($parcelaId);
    }

    /** Ambiente que a escola usa para a parcela: produção se houver rota, senão teste; null sem rota. */
    public function ambienteDisponivel(?int $unidadeId = null, ?string $categoria = null): ?string
    {
        foreach (['producao', 'sandbox'] as $ambiente) {
            if ($this->rota($ambiente, $unidadeId, $categoria) !== null) {
                return $ambiente;
            }
        }
        return null;
    }

    /**
     * Ambiente da parcela pela mesma regra da emissão (unidade da parcela + categoria).
     * A tela usa isto para mostrar o botão Emitir só quando a emissão vai achar rota.
     */
    public function ambienteDaParcela(int $parcelaId, ?string $categoria = null): ?string
    {
        return $this->ambienteDisponivel($this->unidadeDaParcela($parcelaId), $categoria !== '' ? $categoria : null);
    }

    /** Unidade usada na rota: a da parcela quando é uma só; com várias ou nenhuma, vale a rota sem unidade. */
    private function unidadeDaParcela(int $parcelaId): ?int
    {
        $unidades = ($this->unidadesDe)($parcelaId);
        return count($unidades) === 1 ? (int) $unidades[0] : null;
    }

    /** @return array{situacao:string,titulo_id:?int,ambiente:string,motivo:?string} */
    public function emitir(int $parcelaId): array
    {
        try {
            $dados = ($this->dadosDe)($parcelaId);
        } catch (\InvalidArgumentException $e) {
            throw new BancarioException('parcela_invalida', $e->getMessage());
        }
        $p = $dados['parcela'];
        $unidade = $this->unidadeDaParcela($parcelaId);
        $categoria = isset($p['categoria']) && $p['categoria'] !== '' ? (string) $p['categoria'] : null;

        $rota = null;
        $ambiente = null;
        foreach (['producao', 'sandbox'] as $amb) {
            $rota = $this->rota($amb, $unidade, $categoria);
            if ($rota !== null) {
                $ambiente = $amb;
                break;
            }
        }
        if ($rota === null || $ambiente === null) {
            throw new BancarioException('rota_nao_encontrada', 'Cadastre a rota de mensalidade do Banco do Brasil em Financeiro › Bancário › Rotas.');
        }
        $integracaoId = (int) $rota['integracao_id'];
        $metodo = (string) $rota['modalidade'];
        $contexto = $this->contexto($integracaoId);
        $provedor = $this->provedor($integracaoId);

        $enc = $dados['encargos'];
        $vencimento = substr((string) $p['data_vencimento'], 0, 10);
        $dataDesconto = $enc['data_desconto'] ?? null;
        $dataEncargos = $enc['data_multa'] ?? ($enc['data_juros'] ?? null);
        if ($ambiente === 'producao') {
            $end = $dados['endereco'];
            $doc = (string) $dados['documento'];
            $pagador = new PagadorBoleto(strlen($doc) > 11 ? 2 : 1, $doc, (string) $dados['nome'], [
                'endereco' => (string) ($end['logradouro'] ?? ''),
                'bairro' => (string) ($end['bairro'] ?? ''),
                'cidade' => (string) ($end['cidade'] ?? ''),
                'uf' => (string) ($end['uf'] ?? ''),
                'cep' => (string) ($end['cep'] ?? ''),
                'email' => (string) ($p['responsavel_email'] ?? ''),
            ]);
        } else {
            // Teste: o boleto não é pagável. Vai o pagador de teste da integração (o ambiente de teste do BB só aceita
            // os dele) e nenhum dado real de aluno ou responsável sai da escola. Parcela vencida ganha vencimento futuro.
            $pagador = $this->pagadorDeTeste($integracaoId);
            [$vencimento, $dataDesconto, $dataEncargos] = self::datasDeTeste($vencimento, $dataDesconto, $dataEncargos, date('Y-m-d'));
        }
        $convenio = $provedor->numeroConvenio();
        $provedor = $provedor->comPagador($pagador);
        $pedido = new PedidoEmissao(
            'parcela',
            $parcelaId,
            $this->versao($parcelaId, $contexto->ambiente, $convenio),
            $metodo,
            DinheiroBancario::normalizar(number_format((float) $p['valor_cobrado'], 2, '.', '')),
            DinheiroBancario::normalizar((string) $enc['valor_desconto']),
            DinheiroBancario::normalizar((string) $enc['valor_multa']),
            DinheiroBancario::normalizar((string) $enc['valor_juros_dia']),
            $vencimento,
            'mensalidade',
            $metodo,
            $categoria,
            $unidade,
            null,
            date('Y-m-d'),
            ($this->beneficiarioDe)($integracaoId),
            $dataDesconto,
            $dataEncargos
        );

        $registro = new RegistroProvedores();
        $registro->registrar($provedor);
        $resultado = (new EmissorTitulo(new NucleoPdo($this->pdo), $registro))->emitir($contexto, $pedido);
        $motivo = $provedor->ultimoErro();
        (new ConfiguracaoPdo($this->pdo))->registrarLog(
            $integracaoId,
            $ambiente,
            'admin',
            'emitir_parcela',
            $resultado->situacao,
            'Parcela ' . $parcelaId . ($motivo !== null ? '. Banco recusou: ' . $motivo : '')
        );
        return ['situacao' => $resultado->situacao, 'titulo_id' => $resultado->tituloId, 'ambiente' => $ambiente, 'motivo' => $motivo];
    }

    /**
     * Datas do boleto de teste: vencimento no passado vira daqui a 7 dias, e desconto e encargos andam junto,
     * mantendo a distância até o vencimento. Vencimento futuro fica como está.
     *
     * @return array{0:string,1:?string,2:?string}
     */
    public static function datasDeTeste(string $vencimento, ?string $desconto, ?string $encargos, string $hoje): array
    {
        if ($vencimento > $hoje) {
            return [$vencimento, $desconto, $encargos];
        }
        $novo = (new \DateTimeImmutable($hoje))->modify('+7 days');
        $dias = (int) (new \DateTimeImmutable($vencimento))->diff($novo)->format('%r%a');
        $mover = static function (?string $data) use ($dias, $hoje): ?string {
            if ($data === null || $data === '') {
                return null;
            }
            $movida = (new \DateTimeImmutable(substr($data, 0, 10)))->modify(($dias >= 0 ? '+' : '') . $dias . ' days')->format('Y-m-d');
            return $movida >= $hoje ? $movida : null;
        };
        return [$novo->format('Y-m-d'), $mover($desconto), $mover($encargos)];
    }

    private function pagadorDeTeste(int $integracaoId): PagadorBoleto
    {
        $linha = (new ConfiguracaoPdo($this->pdo))->obterIntegracao($integracaoId);
        $config = json_decode((string) ($linha['configuracoes'] ?? ''), true);
        $doc = preg_replace('/\D+/', '', (string) (is_array($config) ? ($config['pagadorTeste'] ?? '') : '')) ?? '';
        if (!in_array(strlen($doc), [11, 14], true)) {
            throw new BancarioException(
                'pagador_teste_ausente',
                'Informe o pagador de teste (CPF ou CNPJ aceito pelo ambiente de teste do BB) na integração, em Financeiro › Bancário › Integrações.'
            );
        }
        return new PagadorBoleto(strlen($doc) === 14 ? 2 : 1, $doc, 'PAGADOR DE TESTE');
    }

    /**
     * Consulta o título no banco e aplica a situação. Registro incerto é confirmado antes.
     *
     * @return array<string,mixed> título atualizado, com situacao_atualizacao e motivo
     */
    public function atualizar(int $tituloId): array
    {
        $nucleo = new NucleoPdo($this->pdo);
        $titulo = $nucleo->titulo($tituloId);
        if ($titulo === null) {
            throw new BancarioException('operacao_ausente', 'Boleto não encontrado.');
        }
        $integracaoId = (int) $titulo['integracao_id'];
        $contexto = $this->contexto($integracaoId);
        $provedor = $this->provedor($integracaoId);
        $registro = new RegistroProvedores();
        $registro->registrar($provedor);

        if (in_array((string) $titulo['status'], ['pendente', 'processando', 'desconhecido'], true) || empty($titulo['linha_digitavel'])) {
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
                'consulta',
                (string) $titulo['metodo']
            );
            (new EmissorTitulo($nucleo, $registro))->consultar($contexto, $pedido);
        }

        $conciliacao = new NucleoWebhookPdo($this->pdo);
        $atual = $conciliacao->titulo($tituloId);
        if ($atual === null) {
            throw new BancarioException('operacao_ausente', 'Boleto não encontrado.');
        }
        // Título e parcela mudam juntos: a quitação em produção não fica pela metade.
        $dono = !$this->pdo->inTransaction();
        if ($dono) {
            $this->pdo->beginTransaction();
        }
        try {
            $resultado = (new AtualizadorTituloBancario($conciliacao, new LiquidacaoParcelaFinanceira()))->atualizar($contexto, $atual, $provedor);
            if ($dono) {
                $this->pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($dono && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        $final = $nucleo->titulo($tituloId) ?? $atual;
        $final['situacao_atualizacao'] = $resultado->situacao;
        $final['quitou_parcela'] = $resultado->quitouRecebivel;
        $final['motivo'] = $resultado->situacao === 'sem_resposta' ? ($provedor->ultimoErro() ?? $resultado->codigoErro) : null;
        return $final;
    }

    /** Texto para a escola depois de Atualizar (mesmo texto em todas as telas). */
    public static function mensagemAtualizacao(array $titulo): string
    {
        $teste = (string) ($titulo['ambiente'] ?? '') !== 'producao';
        $noBanco = (string) ($titulo['status_provedor'] ?? '');
        $valor = !empty($titulo['valor_pago']) ? ' (R$ ' . number_format((float) $titulo['valor_pago'], 2, ',', '.') . ')' : '';
        $texto = match ((string) ($titulo['situacao_atualizacao'] ?? '')) {
            'pago' => 'O banco informa o boleto pago' . $valor . '.' . (!empty($titulo['quitou_parcela']) ? ' Parcela quitada.' : ''),
            'ja_pago' => 'O boleto já estava pago' . $valor . '. Nada mudou.',
            'parcial' => 'O banco informa pagamento parcial. Ficou pendência para conferir.',
            'cancelado' => 'O boleto está baixado no banco.',
            'em_aberto' => 'Boleto em aberto no banco' . ($noBanco !== '' ? ' (situação ' . $noBanco . ')' : '') . '.',
            default => 'O banco não respondeu a consulta. Nada mudou.',
        };
        if (!empty($titulo['motivo'])) {
            $texto .= ' Motivo: ' . $titulo['motivo'];
        }
        return $texto . ($teste ? ' Teste: nenhuma mensalidade foi quitada.' : '');
    }

    /** Texto para a escola depois de Emitir. */
    public static function mensagemEmissao(array $r): string
    {
        $teste = ($r['ambiente'] ?? '') !== 'producao' ? ' Boleto de teste, não pagável.' : '';
        $texto = match ((string) ($r['situacao'] ?? '')) {
            'emitido' => 'Boleto registrado no Banco do Brasil.' . $teste,
            'reutilizado' => 'Esta parcela já tinha boleto pela API. Nenhum boleto novo foi emitido.',
            'desconhecido' => 'O banco não confirmou o registro. Use Atualizar antes de emitir de novo.',
            default => 'O banco não registrou o boleto.',
        };
        return $texto . (!empty($r['motivo']) ? ' Motivo: ' . $r['motivo'] : '');
    }

    /**
     * Títulos da API por parcela (o mais recente de cada uma), para a tela do contrato.
     *
     * @param list<int> $parcelaIds
     * @return array<int,array<string,mixed>>
     */
    public function titulosPorParcela(array $parcelaIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $parcelaIds), static fn (int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }
        try {
            $st = $this->pdo->prepare(
                "SELECT id, origem_id, ambiente, status, status_provedor, nosso_numero, linha_digitavel, valor_pago, pago_em
                 FROM bancario_titulos
                 WHERE origem_tipo = 'parcela' AND origem_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')
                 ORDER BY id DESC'
            );
            $st->execute($ids);
            $linhas = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $mapa = [];
        foreach ($linhas as $linha) {
            $mapa[(int) $linha['origem_id']] ??= $linha;
        }
        return $mapa;
    }

    /**
     * Versão do título: 1 na primeira emissão e a seguinte depois de um boleto baixado ou recusado.
     * Pula a versão cujo nosso número o CNAB já usou no mesmo convênio.
     */
    private function versao(int $parcelaId, AmbienteBancario $ambiente, string $convenio): int
    {
        $st = $this->pdo->prepare(
            "SELECT status, versao FROM bancario_titulos
             WHERE origem_tipo = 'parcela' AND origem_id = ? AND ambiente = ?
             ORDER BY versao DESC LIMIT 1"
        );
        $st->execute([$parcelaId, $ambiente->value]);
        $ultimo = $st->fetch(\PDO::FETCH_ASSOC);
        $versao = 1;
        if (is_array($ultimo)) {
            $versao = (int) $ultimo['versao'];
            if (TravaTitulo::calcular('parcela', $parcelaId, $ambiente->value, (string) $ultimo['status']) === null) {
                $versao++;
            }
        }
        if ($ambiente === AmbienteBancario::Producao) {
            $uso = new NossoNumeroConvenio($this->pdo);
            while ($versao <= 9 && $uso->emUso($convenio, $versao * 1000000000 + $parcelaId, 'api') !== null) {
                $versao++;
            }
        }
        if ($versao > 9 || $versao * 1000000000 + $parcelaId > 9999999999) {
            throw new BancarioException('nosso_numero', 'Esta parcela não tem mais nosso número livre pela API. Fale com o suporte.');
        }
        return $versao;
    }

    /** @return array<string,mixed>|null */
    private function rota(string $ambiente, ?int $unidade, ?string $categoria): ?array
    {
        $rotas = array_values(array_filter(
            (new ConfiguracaoPdo($this->pdo))->listarRotas(),
            fn (array $r): bool => $this->integracaoBbAtiva((int) $r['integracao_id'], $ambiente)
        ));
        foreach (['bolepix', 'boleto'] as $modalidade) {
            $pedido = new PedidoEmissao('parcela', 1, 1, $modalidade, '1.00', '0.00', '0.00', '0.00', date('Y-m-d'), 'mensalidade', $modalidade, $categoria, $unidade, null, date('Y-m-d'));
            try {
                $resolvida = (new RoteadorCobranca())->resolver($rotas, $pedido, $ambiente, 'banco_do_brasil');
                return ['integracao_id' => $resolvida->integracaoId, 'modalidade' => $modalidade];
            } catch (BancarioException $e) {
                if ($e->codigo !== 'rota_nao_encontrada') {
                    throw $e;
                }
            }
        }
        return null;
    }

    private function integracaoBbAtiva(int $integracaoId, string $ambiente): bool
    {
        $linha = (new ConfiguracaoPdo($this->pdo))->obterIntegracao($integracaoId);
        return $linha !== null
            && (string) $linha['provedor_codigo'] === 'banco_do_brasil'
            && (string) $linha['ambiente'] === $ambiente
            && (string) $linha['status'] !== 'suspenso'
            && ($ambiente !== 'producao' || (string) $linha['status'] === 'ativo');
    }

    private function contexto(int $integracaoId): ContextoIntegracao
    {
        $linha = (new ConfiguracaoPdo($this->pdo))->obterIntegracao($integracaoId);
        if ($linha === null || (string) $linha['provedor_codigo'] !== 'banco_do_brasil') {
            throw new BancarioException('configuracao_incompleta', 'Integração do Banco do Brasil não encontrada.');
        }
        $ambiente = AmbienteBancario::deTexto((string) $linha['ambiente']);
        if (!ProvedorCobrancaBancoDoBrasil::ambienteAtendido($ambiente)) {
            throw new BancarioException('oauth_apenas_sandbox', 'Use uma integração de teste (sandbox) ou de produção.');
        }
        if ((string) $linha['status'] === 'suspenso') {
            throw new BancarioException('configuracao_incompleta', 'A integração está suspensa.');
        }
        if ($ambiente === AmbienteBancario::Producao && (string) $linha['status'] !== 'ativo') {
            throw new BancarioException('configuracao_incompleta', 'Ative a integração de produção antes de emitir.');
        }
        return new ContextoIntegracao($this->tenantRef, $integracaoId, (string) $linha['uuid'], $ambiente, (int) ($linha['versao_credencial'] ?? 1), 'banco_do_brasil');
    }

    private function provedor(int $integracaoId): ProvedorCobrancaBancoDoBrasil
    {
        $provedor = ($this->provedorDe)($integracaoId, $this->tenantRef);
        if (!$provedor instanceof ProvedorCobrancaBancoDoBrasil) {
            throw new BancarioException('configuracao_incompleta', 'A integração do Banco do Brasil não está pronta para registrar.');
        }
        return $provedor;
    }

    private function configuracao(): ServicoConfiguracaoBancaria
    {
        return new ServicoConfiguracaoBancaria(
            new ConfiguracaoPdo($this->pdo),
            CatalogoInstituicoes::registro(),
            null,
            null,
            new BeneficiarioUnidadeService($this->pdo)
        );
    }
}
