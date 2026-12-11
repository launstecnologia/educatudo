<?php

namespace App\Modulos\Bancario\Servicos;

use App\Dominio\Escola\Services\BeneficiarioUnidadeService;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\PagadorBoleto;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoOperacao;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Providers\BancoDoBrasil\ProvedorCobrancaBancoDoBrasil;
use App\Modulos\Bancario\Contracts\ProvedorCobrancaApi;
use App\Modulos\Bancario\Catalogo\CatalogoInstituicoes;
use App\Modulos\Bancario\Repositorios\ConfiguracaoPdo;
use App\Modulos\Bancario\Repositorios\NucleoPdo;
use App\Modulos\Bancario\Repositorios\NucleoWebhookPdo;
use App\Modulos\Cnab\Bb\Services\CnabBeneficiarioService;
use App\Modulos\Cnab\Bb\Services\CnabTituloService;
use App\Modulos\Cnab\Bb\Util\CnabBoletoCodigo;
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
    /** @var (\Closure(int,string):?ProvedorCobrancaApi) */
    private \Closure $provedorDe;

    /** @var (\Closure(int):array<string,mixed>) */
    private \Closure $dadosDe;

    /** @var (\Closure(int):?array<string,mixed>) */
    private \Closure $beneficiarioDe;

    private \Closure $unidadesDe;

    /** @var (\Closure(int):array<string,mixed>) leitura sem as travas de emissão (PDF de boleto já emitido) */
    private \Closure $leituraDe;

    public function __construct(
        private readonly \PDO $pdo,
        private readonly string $tenantRef,
        ?\Closure $provedorDe = null,
        ?\Closure $dadosDe = null,
        ?\Closure $beneficiarioDe = null,
        ?\Closure $unidadesDe = null,
        ?\Closure $leituraDe = null
    ) {
        $this->leituraDe = $leituraDe ?? static fn (int $parcelaId): array => (new CnabTituloService())->dadosDaParcela($parcelaId);
        $this->unidadesDe = $unidadesDe ?? static function (int $parcelaId): array {
            try {
                return (new CnabBeneficiarioService())->unidadesDaParcela($parcelaId);
            } catch (\Throwable $e) {
                return [];
            }
        };
        $this->beneficiarioDe = $beneficiarioDe ?? fn (int $integracaoId): ?array => $this->configuracao()->beneficiarioDaIntegracao($integracaoId);
        $this->provedorDe = $provedorDe
            ?? fn (int $integracaoId, string $tenant): ?ProvedorCobrancaApi => (new MontadorProvedorCobrancaSandbox())->montar($this->pdo, $integracaoId, $tenant);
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
            throw new BancarioException('rota_nao_encontrada', 'Cadastre a rota de mensalidade do banco em Financeiro › Bancário › Rotas.');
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
            $this->versao($parcelaId, $contexto->ambiente, $convenio, $provedor),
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
        return ['situacao' => $resultado->situacao, 'titulo_id' => $resultado->tituloId, 'ambiente' => $ambiente, 'motivo' => $motivo, 'banco' => $contexto->provedorCodigo];
    }

    /** Quantas parcelas um pedido de lote emite de uma vez (a tela manda em blocos e mostra o andamento). */
    public const LOTE_MAXIMO = 20;

    /**
     * Emite várias parcelas, uma a uma, pelo mesmo caminho do botão Emitir. Uma recusa não para as outras.
     *
     * @param list<int> $parcelaIds
     * @return list<array{parcela_id:int,situacao:string,mensagem:string}>
     */
    public function emitirLote(array $parcelaIds): array
    {
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $parcelaIds), static fn (int $id): bool => $id > 0))), 0, self::LOTE_MAXIMO);
        $saida = [];
        foreach ($ids as $id) {
            try {
                $r = $this->emitir($id);
                $saida[] = ['parcela_id' => $id, 'situacao' => (string) $r['situacao'], 'mensagem' => self::mensagemEmissao($r)];
            } catch (BancarioException $e) {
                $saida[] = ['parcela_id' => $id, 'situacao' => 'falha', 'mensagem' => $e->getMessage()];
            } catch (\Throwable $e) {
                error_log('[EmissaoParcelaBancaria::emitirLote] parcela ' . $id . ': ' . $e->getMessage());
                $saida[] = ['parcela_id' => $id, 'situacao' => 'falha', 'mensagem' => 'Erro inesperado nesta parcela; as outras seguiram. Veja o log do servidor.'];
            }
        }
        return $saida;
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
                'Informe o pagador de teste (CPF ou CNPJ aceito pelo ambiente de teste do banco) na integração, em Financeiro › Bancário › Integrações.'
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
        $final['conferidos'] = $resultado->conferidos;
        $final['divergencias'] = str_starts_with((string) $resultado->codigoErro, 'valores_divergentes: ')
            ? substr((string) $resultado->codigoErro, strlen('valores_divergentes: '))
            : null;
        return $final;
    }

    /**
     * Baixa (cancela) o boleto no banco. Antes confere a situação: boleto pago ou já baixado não é baixado de novo.
     * A parcela continua como está; depois da baixa a escola pode emitir outro boleto para ela.
     *
     * @return array{situacao:string,titulo_id:int,ambiente:string,motivo:?string,atualizacao:array<string,mixed>}
     */
    public function baixar(int $tituloId): array
    {
        $antes = $this->atualizar($tituloId);
        $ambiente = (string) ($antes['ambiente'] ?? '');
        $base = ['titulo_id' => $tituloId, 'ambiente' => $ambiente, 'motivo' => $antes['motivo'] ?? null, 'atualizacao' => $antes, 'banco' => $this->bancoDaIntegracao((int) ($antes['integracao_id'] ?? 0))];
        $situacao = (string) ($antes['situacao_atualizacao'] ?? '');
        if ($situacao !== 'em_aberto') {
            $mapa = ['pago' => 'pago', 'ja_pago' => 'pago', 'parcial' => 'pago', 'pago_apos_baixa' => 'pago',
                'cancelado' => 'ja_baixado', 'baixa_pendente' => 'ja_baixado'];
            return ['situacao' => $mapa[$situacao] ?? 'sem_resposta'] + $base;
        }

        $integracaoId = (int) $antes['integracao_id'];
        $provedor = $this->provedor($integracaoId);
        $resultado = $provedor->baixarBoleto($this->contexto($integracaoId), (string) $antes['nosso_numero']);
        $motivo = $provedor->ultimoErro();
        if ($resultado->ok) {
            $novo = (new MaquinaEstadoTitulo())->transicionar((string) $antes['status'], 'cancelado');
            (new NucleoPdo($this->pdo))->atualizarTitulo($tituloId, ['status' => $novo, 'status_provedor' => 'baixado']);
        }
        (new ConfiguracaoPdo($this->pdo))->registrarLog(
            $integracaoId,
            $ambiente,
            'admin',
            'baixar_boleto',
            $resultado->ok ? 'baixado' : 'falha',
            'Título ' . $tituloId . ($motivo !== null ? '. Banco recusou: ' . $motivo : '')
        );
        return ['situacao' => $resultado->ok ? 'baixado' : 'falha', 'motivo' => $motivo] + $base;
    }

    /**
     * Ambiente de teste: pede ao BB que simule o pagamento do boleto (pelo Pix do BolePix).
     * Não mexe no título nem na parcela: quem quita é o Atualizar, pelo mesmo caminho de um pagamento real.
     *
     * @return array{situacao:string,motivo:?string,titulo_id:int}
     */
    public function simularPagamentoTeste(int $tituloId): array
    {
        $st = $this->pdo->prepare('SELECT id, integracao_id, ambiente, status, pix_copia_cola FROM bancario_titulos WHERE id = ?');
        $st->execute([$tituloId]);
        $t = $st->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($t)) {
            throw new BancarioException('operacao_ausente', 'Boleto não encontrado.');
        }
        if ((string) $t['ambiente'] === 'producao') {
            throw new BancarioException('somente_teste', 'Simular pagamento só existe no ambiente de teste. Em produção quem paga é o responsável.');
        }
        if (!in_array((string) $t['status'], ['emitido', 'vencido'], true)) {
            throw new BancarioException('boleto_indisponivel', 'Este boleto não está em aberto (' . $t['status'] . '). Use Atualizar.');
        }
        $pix = trim((string) ($t['pix_copia_cola'] ?? ''));
        if ($pix === '') {
            throw new BancarioException('boleto_indisponivel', 'Este boleto foi emitido sem Pix. O teste do BB só simula pagamento pelo Pix do boleto (BolePix).');
        }
        $integracaoId = (int) $t['integracao_id'];
        $provedor = $this->provedor($integracaoId);
        if (!$provedor instanceof ProvedorCobrancaBancoDoBrasil) {
            throw new BancarioException('somente_teste', 'Simular pagamento só existe no ambiente de teste do Banco do Brasil.');
        }
        $resultado = $provedor->simularPagamentoTeste($this->contexto($integracaoId), $pix);
        $motivo = $provedor->ultimoErro();
        (new ConfiguracaoPdo($this->pdo))->registrarLog(
            $integracaoId,
            (string) $t['ambiente'],
            'admin',
            'simular_pagamento',
            $resultado->ok ? 'enviado' : 'falha',
            'Título ' . $tituloId . ($motivo !== null ? '. Banco recusou: ' . $motivo : '')
        );
        return ['situacao' => $resultado->ok ? 'enviado' : 'falha', 'motivo' => $motivo, 'titulo_id' => $tituloId];
    }

    public static function mensagemSimulacao(array $r): string
    {
        return ($r['situacao'] ?? '') === 'enviado'
            ? 'Pagamento simulado no teste do BB. Clique em Atualizar para o sistema buscar o pagamento e quitar a parcela (o banco pode levar alguns minutos).'
            : 'O banco não aceitou a simulação de pagamento.' . (!empty($r['motivo']) ? ' Motivo: ' . $r['motivo'] : '');
    }

    /** Texto para a escola depois de Baixar. */
    public static function mensagemBaixa(array $r): string
    {
        $teste = ($r['ambiente'] ?? '') !== 'producao' ? ' (teste)' : '';
        $texto = match ((string) ($r['situacao'] ?? '')) {
            'baixado' => 'Boleto baixado no ' . self::nomeBanco($r) . $teste . '. A parcela continua em aberto e pode receber um boleto novo.',
            'ja_baixado' => 'O boleto já estava baixado no banco. Nada mudou.',
            'pago' => 'O boleto não foi baixado: ' . lcfirst(self::mensagemAtualizacao($r['atualizacao'] ?? [])),
            'sem_resposta' => 'O boleto não foi baixado: o banco não respondeu a consulta.',
            default => 'O banco não baixou o boleto.',
        };
        return $texto . (!empty($r['motivo']) && ($r['situacao'] ?? '') !== 'pago' ? ' Motivo: ' . $r['motivo'] : '');
    }

    /**
     * Boleto da API para o responsável: os dados da ficha de compensação (o mesmo desenho do CNAB) e o Pix.
     * Só boleto em aberto e com código de barras; o de teste sai marcado como não pagável e com o pagador de teste.
     *
     * @return array{titulo:array<string,mixed>,carteira:array<string,mixed>,boleto:array<string,string>,pix:string,aluno_nome:string,descricao:string,beneficiario:array<string,mixed>,modo:string}
     */
    /** Nome e código (com dígito) do banco no topo da ficha de compensação. */
    private const FICHA_BANCO = [
        'banco_do_brasil' => ['Banco do Brasil S.A.', '001-9'],
        'itau' => ['Itaú Unibanco S.A.', '341-7'],
    ];

    public function paginaBoleto(int $tituloId): array
    {
        $st = $this->pdo->prepare(
            'SELECT t.*, i.configuracoes, i.provedor_codigo, c.agencia, c.digito_agencia, c.numero_conta, c.digito_conta
             FROM bancario_titulos t
             INNER JOIN bancario_integracoes i ON i.id = t.integracao_id
             INNER JOIN bancario_contas c ON c.id = i.conta_id
             WHERE t.id = :id'
        );
        $st->execute(['id' => $tituloId]);
        $t = $st->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($t)) {
            throw new BancarioException('operacao_ausente', 'Boleto não encontrado.');
        }
        if (!in_array((string) $t['status'], ['emitido', 'vencido'], true)) {
            throw new BancarioException('boleto_indisponivel', 'Este boleto não está em aberto no banco (' . $t['status'] . '). Use Atualizar ou emita outro.');
        }
        $barras = preg_replace('/\D+/', '', (string) $t['codigo_barras']) ?? '';
        if (strlen($barras) !== 44) {
            throw new BancarioException('boleto_indisponivel', 'O banco não devolveu o código de barras deste boleto. Use Atualizar.');
        }
        $linha = CnabBoletoCodigo::linhaDigitavel($barras);
        $cfg = json_decode((string) ($t['configuracoes'] ?? ''), true);
        $cfg = is_array($cfg) ? $cfg : [];
        $snap = json_decode((string) ($t['snapshot_regras'] ?? ''), true);
        $beneficiario = is_array($snap) && is_array($snap['beneficiario'] ?? null) ? $snap['beneficiario'] : [];
        $producao = (string) $t['ambiente'] === 'producao';

        $dados = ($this->leituraDe)((int) $t['origem_id']);
        $p = $dados['parcela'] ?? [];
        $vencimento = substr((string) $t['data_vencimento'], 0, 10);
        // Desconto até X dias antes do vencimento do boleto, como na parcela (o boleto de teste tem vencimento movido).
        $dataDesconto = null;
        $descontoParcela = $dados['encargos']['data_desconto'] ?? null;
        if ($descontoParcela && !empty($p['data_vencimento'])) {
            $dias = (int) ((strtotime(substr((string) $p['data_vencimento'], 0, 10)) - strtotime((string) $descontoParcela)) / 86400);
            $dataDesconto = date('Y-m-d', strtotime($vencimento . ' -' . $dias . ' days'));
        }
        if ($producao) {
            $end = $dados['endereco'] ?? [];
            $pagador = [
                'pagador_nome' => (string) ($dados['nome'] ?? ''),
                'pagador_documento' => (string) ($dados['documento'] ?? ''),
                'pagador_logradouro' => (string) ($end['logradouro'] ?? ''),
                'pagador_bairro' => (string) ($end['bairro'] ?? ''),
                'pagador_cidade' => (string) ($end['cidade'] ?? ''),
                'pagador_uf' => (string) ($end['uf'] ?? ''),
                'pagador_cep' => (string) ($end['cep'] ?? ''),
            ];
        } else {
            $pagador = [
                'pagador_nome' => 'PAGADOR DE TESTE',
                'pagador_documento' => preg_replace('/\D+/', '', (string) ($cfg['pagadorTeste'] ?? '')) ?? '',
            ];
        }

        return [
            'titulo' => [
                'nosso_numero' => (string) $t['nosso_numero'],
                'seu_numero' => (string) ($t['seu_numero'] ?? ''),
                'valor_nominal' => (float) $t['valor_original'],
                'valor_desconto' => (float) ($t['valor_desconto'] ?? 0),
                'data_desconto' => $dataDesconto,
                'valor_juros_dia' => (float) ($t['valor_juros'] ?? 0),
                'valor_multa' => (float) ($t['valor_multa'] ?? 0),
                'data_vencimento' => $vencimento,
            ] + $pagador,
            'carteira' => [
                'agencia' => (string) ($t['agencia'] ?? ''),
                'digito_agencia' => (string) ($t['digito_agencia'] ?? ''),
                'numero_conta' => (string) ($t['numero_conta'] ?? ''),
                'digito_conta' => (string) ($t['digito_conta'] ?? ''),
                'carteira_cobranca' => (string) ($cfg['numeroCarteira'] ?? ($cfg['codigoCarteira'] ?? '')),
                'variacao' => (string) ($cfg['numeroVariacaoCarteira'] ?? ''),
                'banco_nome' => self::FICHA_BANCO[(string) ($t['provedor_codigo'] ?? '')][0] ?? 'Banco do Brasil S.A.',
                'banco_codigo' => self::FICHA_BANCO[(string) ($t['provedor_codigo'] ?? '')][1] ?? '001-9',
                'nome_beneficiario' => (string) ($beneficiario['razao_social'] ?? ''),
                'documento_beneficiario' => (string) ($beneficiario['documento'] ?? ''),
            ],
            'boleto' => [
                'codigo_barras' => $barras,
                'linha_digitavel' => $linha,
                'linha_digitavel_numeros' => preg_replace('/\D+/', '', $linha) ?? '',
                'nosso_numero_impresso' => (string) $t['nosso_numero'],
            ],
            'pix' => (string) ($t['pix_copia_cola'] ?? ''),
            'aluno_nome' => (string) ($p['aluno_nome'] ?? ''),
            'descricao' => (string) ($p['descricao'] ?? ''),
            'beneficiario' => $beneficiario,
            'modo' => $producao ? 'oficial' : 'teste',
        ];
    }

    /**
     * Boletos da API que o responsável pode pagar (portal e app): só de produção e em aberto.
     * Boleto de teste nunca chega aos pais.
     *
     * @param list<int> $parcelaIds
     * @return array<int,array{id:int,linha_digitavel:string,codigo_barras:string,pix_copia_cola:?string}> por parcela
     */
    public function boletosDoResponsavel(array $parcelaIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $parcelaIds), static fn (int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }
        try {
            $st = $this->pdo->prepare(
                "SELECT id, origem_id, linha_digitavel, codigo_barras, pix_copia_cola
                 FROM bancario_titulos
                 WHERE origem_tipo = 'parcela' AND ambiente = 'producao' AND status IN ('emitido','vencido')
                   AND codigo_barras IS NOT NULL AND origem_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')
                 ORDER BY id DESC'
            );
            $st->execute($ids);
            $linhas = $st->fetchAll(\PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            return [];
        }
        $saida = [];
        foreach ($linhas as $l) {
            $parcela = (int) $l['origem_id'];
            if (isset($saida[$parcela])) {
                continue;
            }
            $barras = preg_replace('/\D+/', '', (string) $l['codigo_barras']) ?? '';
            if (strlen($barras) !== 44) {
                continue;
            }
            $saida[$parcela] = [
                'id' => (int) $l['id'],
                'linha_digitavel' => CnabBoletoCodigo::linhaDigitavel($barras),
                'codigo_barras' => $barras,
                'pix_copia_cola' => ($l['pix_copia_cola'] ?? '') !== '' ? (string) $l['pix_copia_cola'] : null,
            ];
        }
        return $saida;
    }

    /** O boleto é de uma parcela deste aluno e o responsável pode vê-lo (produção, em aberto)? */
    public function boletoDoAluno(int $tituloId, int $alunoId): bool
    {
        try {
            $st = $this->pdo->prepare(
                "SELECT t.origem_id FROM bancario_titulos t
                 INNER JOIN finance_installments fi ON fi.id = t.origem_id
                 INNER JOIN finance_contracts fc ON fc.id = fi.contract_id
                 WHERE t.id = ? AND t.origem_tipo = 'parcela' AND fc.aluno_id = ?"
            );
            $st->execute([$tituloId, $alunoId]);
            $parcela = $st->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
        if ($parcela === false) {
            return false;
        }
        return (int) (($this->boletosDoResponsavel([(int) $parcela])[(int) $parcela]['id'] ?? 0)) === $tituloId;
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
            'baixa_pendente' => 'O boleto está baixado no sistema, mas o banco ainda mostra' . ($noBanco !== '' ? ' a situação ' . $noBanco : ' outra situação') . '. Se continuar assim, confira no banco.',
            'pago_apos_baixa' => 'Atenção: o banco informa este boleto PAGO' . $valor . ', mas ele estava baixado no sistema. Ficou pendência para conferir; a parcela não foi quitada sozinha.',
            'em_aberto' => 'Boleto em aberto no banco' . ($noBanco !== '' ? ' (situação ' . $noBanco . ')' : '') . '.',
            default => 'O banco não respondeu a consulta. Nada mudou.',
        };
        if (!empty($titulo['motivo'])) {
            $texto .= ' Motivo: ' . $titulo['motivo'];
        }
        $nomes = ['valor_original' => 'valor', 'data_vencimento' => 'vencimento', 'valor_desconto' => 'desconto', 'valor_multa' => 'multa', 'valor_juros' => 'juros'];
        $conferidos = array_values(array_intersect_key($nomes, array_flip($titulo['conferidos'] ?? [])));
        if ($conferidos !== [] && empty($titulo['divergencias'])) {
            $texto .= ' Conferido com o banco: ' . implode(', ', $conferidos) . '.';
        }
        if (!empty($titulo['divergencias'])) {
            $texto .= ' Atenção: o banco gravou diferente do que enviamos (' . $titulo['divergencias'] . '). Ficou pendência para conferir.';
        }
        return $texto . ($teste ? ' Teste: nenhuma mensalidade foi quitada.' : '');
    }

    /** Nome do banco para as mensagens (o BB quando o resultado não diz). */
    private static function nomeBanco(array $r): string
    {
        return CatalogoInstituicoes::nome((string) ($r['banco'] ?? 'banco_do_brasil'));
    }

    private function bancoDaIntegracao(int $integracaoId): string
    {
        $linha = $integracaoId > 0 ? (new ConfiguracaoPdo($this->pdo))->obterIntegracao($integracaoId) : null;
        return $linha !== null ? (string) $linha['provedor_codigo'] : 'banco_do_brasil';
    }

    /** Texto para a escola depois de Emitir. */
    public static function mensagemEmissao(array $r): string
    {
        $teste = ($r['ambiente'] ?? '') !== 'producao' ? ' Boleto de teste, não pagável.' : '';
        $texto = match ((string) ($r['situacao'] ?? '')) {
            'emitido' => 'Boleto registrado no ' . self::nomeBanco($r) . '.' . $teste,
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
                "SELECT id, origem_id, ambiente, status, status_provedor, nosso_numero, linha_digitavel, valor_pago, pago_em,
                        CASE WHEN pix_copia_cola IS NULL OR pix_copia_cola = '' THEN 0 ELSE 1 END AS tem_pix,
                        (SELECT i.provedor_codigo FROM bancario_integracoes i WHERE i.id = bancario_titulos.integracao_id) AS provedor_codigo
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
    private function versao(int $parcelaId, AmbienteBancario $ambiente, string $convenio, ProvedorCobrancaApi $provedor): int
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
        // O CNAB que roda hoje é o do BB: só ele pode já ter usado o mesmo nosso número no convênio.
        if ($ambiente === AmbienteBancario::Producao && $provedor->codigo() === 'banco_do_brasil') {
            $uso = new NossoNumeroConvenio($this->pdo);
            while ($versao <= 9 && $uso->emUso($convenio, $versao * 1000000000 + $parcelaId, 'api') !== null) {
                $versao++;
            }
        }
        if ($versao > 9 || $provedor->nossoNumeroDe($versao, $parcelaId) === null) {
            throw new BancarioException('nosso_numero', 'Esta parcela não tem mais nosso número livre pela API. Fale com o suporte.');
        }
        return $versao;
    }

    /** @return array<string,mixed>|null */
    private function rota(string $ambiente, ?int $unidade, ?string $categoria): ?array
    {
        $rotas = array_values(array_filter(
            (new ConfiguracaoPdo($this->pdo))->listarRotas(),
            fn (array $r): bool => $this->integracaoApiAtiva((int) $r['integracao_id'], $ambiente)
        ));
        foreach (['bolepix', 'boleto'] as $modalidade) {
            $pedido = new PedidoEmissao('parcela', 1, 1, $modalidade, '1.00', '0.00', '0.00', '0.00', date('Y-m-d'), 'mensalidade', $modalidade, $categoria, $unidade, null, date('Y-m-d'));
            try {
                $resolvida = (new RoteadorCobranca())->resolver($rotas, $pedido, $ambiente, '');
                return ['integracao_id' => $resolvida->integracaoId, 'modalidade' => $modalidade];
            } catch (BancarioException $e) {
                if ($e->codigo !== 'rota_nao_encontrada') {
                    throw $e;
                }
            }
        }
        return null;
    }

    /** Bancos que registram boleto por API pelo mesmo caminho (emitir, atualizar, baixar). */
    public const BANCOS_API = ['banco_do_brasil', 'itau'];

    private function integracaoApiAtiva(int $integracaoId, string $ambiente): bool
    {
        $linha = (new ConfiguracaoPdo($this->pdo))->obterIntegracao($integracaoId);
        return $linha !== null
            && in_array((string) $linha['provedor_codigo'], self::BANCOS_API, true)
            && (string) $linha['ambiente'] === $ambiente
            && (string) $linha['status'] !== 'suspenso'
            && ($ambiente !== 'producao' || (string) $linha['status'] === 'ativo');
    }

    private function contexto(int $integracaoId): ContextoIntegracao
    {
        $linha = (new ConfiguracaoPdo($this->pdo))->obterIntegracao($integracaoId);
        if ($linha === null || !in_array((string) $linha['provedor_codigo'], self::BANCOS_API, true)) {
            throw new BancarioException('configuracao_incompleta', 'Integração bancária por API não encontrada.');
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
        return new ContextoIntegracao($this->tenantRef, $integracaoId, (string) $linha['uuid'], $ambiente, (int) ($linha['versao_credencial'] ?? 1), (string) $linha['provedor_codigo']);
    }

    private function provedor(int $integracaoId): ProvedorCobrancaApi
    {
        $provedor = ($this->provedorDe)($integracaoId, $this->tenantRef);
        if (!$provedor instanceof ProvedorCobrancaApi) {
            throw new BancarioException('configuracao_incompleta', 'A integração do banco não está pronta para registrar.');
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
