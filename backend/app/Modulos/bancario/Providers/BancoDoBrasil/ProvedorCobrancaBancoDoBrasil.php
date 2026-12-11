<?php

namespace App\Modulos\Bancario\Providers\BancoDoBrasil;

use App\Modulos\Bancario\Seguranca\SanitizadorBancario;
use App\Modulos\Bancario\Contracts\AutenticacaoBancariaInterface;
use App\Modulos\Bancario\Contracts\ProvedorBancarioInterface;
use App\Modulos\Bancario\Contracts\ProvedorBolePixInterface;
use App\Modulos\Bancario\Contracts\ProvedorBoletoInterface;
use App\Modulos\Bancario\Contracts\ProvedorCobrancaApi;
use App\Modulos\Bancario\Contracts\TransporteApiBancario;
use App\Modulos\Bancario\DTO\CapacidadesProvedor;
use App\Modulos\Bancario\DTO\ContextoIntegracao;
use App\Modulos\Bancario\DTO\DetalheBoletoConsultado;
use App\Modulos\Bancario\DTO\PagadorBoleto;
use App\Modulos\Bancario\DTO\PedidoEmissao;
use App\Modulos\Bancario\DTO\ResultadoProvedor;
use App\Modulos\Bancario\Enums\AmbienteBancario;
use App\Modulos\Bancario\Exceptions\BancarioException;
use App\Modulos\Bancario\Servicos\LeitorDecimalJson;

/**
 * Registra boleto ou BolePix no sandbox com um único POST /boletos.
 */
final class ProvedorCobrancaBancoDoBrasil implements ProvedorCobrancaApi, AutenticacaoBancariaInterface
{
    private readonly DescritorBancoDoBrasil $descritor;

    /**
     * @param array<string,string> $configuracao
     */
    public function __construct(
        private readonly array $configuracao,
        private readonly ClienteOAuthBancoDoBrasil $oauth,
        private readonly TransporteApiBancario $transporte,
        private readonly MontadorRegistroBoleto $montador = new MontadorRegistroBoleto()
    ) {
        $this->descritor = new DescritorBancoDoBrasil();
    }

    public function codigo(): string
    {
        return $this->descritor->codigo();
    }

    public function capacidades(AmbienteBancario $ambiente): CapacidadesProvedor
    {
        return $this->descritor->capacidades($ambiente);
    }

    public function esquemaConfiguracao(): array
    {
        return $this->descritor->esquemaConfiguracao();
    }

    public function validarConfiguracao(array $configuracao): array
    {
        return $this->descritor->validarConfiguracao($configuracao);
    }

    public function testarConexao(ContextoIntegracao $contexto, array $configuracao): ResultadoProvedor
    {
        return $this->descritor->testarConexao($contexto, $configuracao);
    }

    public function urlDoToken(AmbienteBancario $ambiente): string
    {
        return $this->descritor->urlDoToken($ambiente);
    }

    public function escopos(AmbienteBancario $ambiente): array
    {
        return $this->descritor->escopos($ambiente);
    }

    public function comPagador(PagadorBoleto $pagador): self
    {
        $novo = new self($this->configuracao, $this->oauth, $this->transporte, $this->montador);
        $novo->pagador = $pagador;
        return $novo;
    }

    private ?PagadorBoleto $pagador = null;

    /** Motivo devolvido pelo banco na última chamada recusada (sem segredo, curto). */
    private ?string $ultimoErro = null;

    public function ultimoErro(): ?string
    {
        return $this->ultimoErro;
    }

    /** Convênio configurado (só dígitos), sem expor credenciais. */
    public function numeroConvenio(): string
    {
        return preg_replace('/\D+/', '', (string) ($this->configuracao['numeroConvenio'] ?? '')) ?? '';
    }

    /** numeroTituloCliente: 000 + convênio (7) + versão × 10⁹ + id da origem (10). */
    public function nossoNumeroDe(int $versao, int $origemId): ?string
    {
        $convenio = $this->numeroConvenio();
        $sequencia = $versao * 1000000000 + $origemId;
        if ($versao < 1 || $origemId < 1 || $sequencia > 9999999999 || $convenio === '' || strlen($convenio) > 7) {
            return null;
        }
        return '000' . str_pad($convenio, 7, '0', STR_PAD_LEFT) . str_pad((string) $sequencia, 10, '0', STR_PAD_LEFT);
    }

    public function nossoNumeroValido(string $nossoNumero): bool
    {
        return (bool) preg_match('/^\d{20}$/', $nossoNumero);
    }

    public function temPagador(): bool
    {
        return $this->pagador instanceof PagadorBoleto;
    }

    public function registrarBoleto(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor
    {
        return $this->registrar($contexto, $pedido, false);
    }

    public function registrarBolePix(ContextoIntegracao $contexto, PedidoEmissao $pedido, string $chaveIdempotencia): ResultadoProvedor
    {
        return $this->registrar($contexto, $pedido, true);
    }

    public function consultarBoleto(ContextoIntegracao $contexto, string $chaveIdempotencia): ResultadoProvedor
    {
        if (!self::ambienteAtendido($contexto->ambiente)) {
            return new ResultadoProvedor(false, 'recusado', false);
        }
        if (!preg_match('/^\d{20}$/', $chaveIdempotencia)) {
            throw new BancarioException('consulta_sem_identificador', 'A consulta de sandbox precisa do nosso número de 20 dígitos.');
        }
        try {
            $url = TransporteCurlCobrancaBancoDoBrasil::host($contexto->ambiente) . '/boletos/' . $chaveIdempotencia . '?' . $this->query([
                'numeroConvenio' => $this->convenio(),
            ]);
            $resposta = $this->transporte->enviar('GET', $url, null, [
                'Authorization' => $this->autorizacao($contexto),
            ]);
        } catch (BancarioException $e) {
            return new ResultadoProvedor(false, $this->tipoDaExcecao($e), false);
        }
        if ($resposta['timeout'] !== null) {
            return new ResultadoProvedor(false, 'timeout_' . $resposta['timeout'], false);
        }
        if ((int) $resposta['status'] === 404) {
            return new ResultadoProvedor(false, 'nao_encontrado', false);
        }
        if ((int) $resposta['status'] !== 200) {
            return $this->falhaHttp((int) $resposta['status']);
        }
        $json = json_decode($resposta['corpo'], true);
        if (!is_array($json)) {
            return new ResultadoProvedor(false, 'resposta_invalida', false);
        }
        return new ResultadoProvedor(
            true,
            null,
            true,
            $chaveIdempotencia,
            $chaveIdempotencia,
            $this->texto($json['codigoLinhaDigitavel'] ?? null),
            $this->texto($json['textoCodigoBarrasTituloCobranca'] ?? null),
            null,
            null,
            'consultado'
        );
    }

    public function detalhar(ContextoIntegracao $contexto, string $nossoNumero): DetalheBoletoConsultado
    {
        if (!self::ambienteAtendido($contexto->ambiente)) {
            return new DetalheBoletoConsultado(false, null, null, 'recusado');
        }
        if (!preg_match('/^\d{20}$/', $nossoNumero)) {
            return new DetalheBoletoConsultado(false, null, null, 'consulta_sem_identificador');
        }
        try {
            $url = TransporteCurlCobrancaBancoDoBrasil::host($contexto->ambiente) . '/boletos/' . $nossoNumero . '?' . $this->query([
                'numeroConvenio' => $this->convenio(),
            ]);
            $resposta = $this->transporte->enviar('GET', $url, null, [
                'Authorization' => $this->autorizacao($contexto),
            ]);
        } catch (BancarioException $e) {
            return new DetalheBoletoConsultado(false, null, null, $this->tipoDaExcecao($e));
        }
        if ($resposta['timeout'] !== null) {
            return new DetalheBoletoConsultado(false, null, null, 'timeout_' . $resposta['timeout']);
        }
        if ((int) $resposta['status'] === 404) {
            return new DetalheBoletoConsultado(false, null, null, 'nao_encontrado');
        }
        if ((int) $resposta['status'] !== 200) {
            return new DetalheBoletoConsultado(false, null, null, 'recusado');
        }
        try {
            $valor = LeitorDecimalJson::decimal($resposta['corpo'], 'valorPagoSacado');
            $estado = LeitorDecimalJson::inteiro($resposta['corpo'], 'codigoEstadoTituloCobranca');
        } catch (BancarioException) {
            return new DetalheBoletoConsultado(false, null, null, 'resposta_invalida');
        }
        if ($valor === null && $estado === null) {
            return new DetalheBoletoConsultado(false, null, null, 'resposta_invalida');
        }
        return new DetalheBoletoConsultado(true, $valor, $estado, null, self::dataDoBanco($resposta['corpo']), self::registradoNoBanco($resposta['corpo']));
    }

    /**
     * Valores que o BB gravou no registro (RespostaDetalhamentoBoleto), para conferir com o que mandamos.
     * Campo ausente ou fora do padrão fica de fora: não há o que comparar.
     *
     * @return array<string,string>
     */
    public static function registradoNoBanco(string $corpo): array
    {
        $saida = [];
        foreach ([
            'valor_original' => 'valorOriginalTituloCobranca',
            'valor_desconto' => 'valorDescontoTitulo',
            'valor_multa' => 'valorMultaTituloCobranca',
            'valor_juros' => 'valorJuroMoraTitulo',
        ] as $nosso => $campo) {
            try {
                $valor = LeitorDecimalJson::decimal($corpo, $campo);
            } catch (BancarioException) {
                $valor = null;
            }
            if ($valor !== null) {
                $saida[$nosso] = $valor;
            }
        }
        $dados = json_decode($corpo, true);
        $venc = is_array($dados) ? (string) ($dados['dataVencimentoTituloCobranca'] ?? '') : '';
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $venc, $m)) {
            $saida['data_vencimento'] = $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        return $saida;
    }

    /** Data de crédito da liquidação ou, na falta dela, a do recebimento; o BB manda dd.mm.aaaa. */
    public static function dataDoBanco(string $corpo): ?string
    {
        $json = json_decode($corpo, true);
        if (!is_array($json)) {
            return null;
        }
        foreach (['dataCreditoLiquidacao', 'dataRecebimentoTitulo'] as $campo) {
            $texto = trim((string) ($json[$campo] ?? ''));
            if (preg_match('/^(\d{2})[.\/](\d{2})[.\/](\d{4})$/', $texto, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return $m[3] . '-' . $m[2] . '-' . $m[1];
            }
        }
        return null;
    }

    /** Teste (sandbox) e produção. Homologação do BB é o próprio sandbox. */
    public static function ambienteAtendido(AmbienteBancario $ambiente): bool
    {
        return $ambiente === AmbienteBancario::Sandbox || $ambiente === AmbienteBancario::Producao;
    }

    public function alterarBoleto(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor
    {
        throw new BancarioException('comunicacao_indisponivel', 'Alteração de boleto fica fora desta fase. Nenhuma cobrança nova foi emitida.');
    }

    /**
     * Pede ao BB a baixa (cancelamento) do boleto: POST /boletos/{id}/baixar com o convênio (RequisicaoBaixaBoleto).
     * 200 = baixa aceita; o título só vira "cancelado" no nosso lado depois disso.
     */
    public function baixarBoleto(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor
    {
        $this->ultimoErro = null;
        if (!self::ambienteAtendido($contexto->ambiente)) {
            return new ResultadoProvedor(false, 'recusado', false);
        }
        if (!preg_match('/^\d{20}$/', $idExterno)) {
            $this->ultimoErro = 'Boleto sem o número do banco (20 dígitos).';
            return new ResultadoProvedor(false, 'consulta_sem_identificador', false);
        }
        try {
            $url = TransporteCurlCobrancaBancoDoBrasil::host($contexto->ambiente) . '/boletos/' . $idExterno . '/baixar?' . $this->query();
            $resposta = $this->transporte->enviar('POST', $url, json_encode(['numeroConvenio' => $this->convenio()]), [
                'Authorization' => $this->autorizacao($contexto),
                'Content-Type' => 'application/json',
            ]);
        } catch (BancarioException $e) {
            $this->ultimoErro = SanitizadorBancario::limparTexto($e->getMessage());
            return new ResultadoProvedor(false, $this->tipoDaExcecao($e), false);
        }
        if ($resposta['timeout'] !== null) {
            $this->ultimoErro = 'Sem resposta do banco (' . $resposta['timeout'] . ').';
            return new ResultadoProvedor(false, 'timeout_' . $resposta['timeout'], false, $idExterno, $idExterno);
        }
        $status = (int) $resposta['status'];
        if ($status !== 200) {
            return $this->falhaHttp($status, (string) ($resposta['corpo'] ?? ''));
        }
        return new ResultadoProvedor(true, null, true, $idExterno, $idExterno, null, null, null, null, 'baixado');
    }

    private function registrar(ContextoIntegracao $contexto, PedidoEmissao $pedido, bool $bolepix): ResultadoProvedor
    {
        if (!self::ambienteAtendido($contexto->ambiente)) {
            return new ResultadoProvedor(false, 'recusado', false);
        }
        if (!$this->pagador instanceof PagadorBoleto) {
            return new ResultadoProvedor(false, 'recusado', false);
        }
        try {
            $montado = $this->montador->montar($pedido, $this->pagador, $this->configuracao, $bolepix);
            $json = $this->montador->json($montado['corpo'], $montado['decimais']);
            $url = TransporteCurlCobrancaBancoDoBrasil::host($contexto->ambiente) . '/boletos?' . $this->query();
            $resposta = $this->transporte->enviar('POST', $url, $json, [
                'Authorization' => $this->autorizacao($contexto),
                'Content-Type' => 'application/json',
            ]);
        } catch (BancarioException $e) {
            $this->ultimoErro = SanitizadorBancario::limparTexto($e->getMessage());
            return new ResultadoProvedor(false, $this->tipoDaExcecao($e), false);
        }
        if ($resposta['timeout'] !== null) {
            $this->ultimoErro = 'Sem resposta do banco (' . $resposta['timeout'] . ').';
            return new ResultadoProvedor(false, 'timeout_' . $resposta['timeout'], false, null, $montado['corpo']['numeroTituloCliente']);
        }
        $status = (int) $resposta['status'];
        if ($status !== 201) {
            if (in_array($status, [200, 500, 503], true)) {
                $this->ultimoErro = self::motivoDoBanco($status, (string) ($resposta['corpo'] ?? ''));
                return new ResultadoProvedor(false, 'registro_incerto', false, null, $montado['corpo']['numeroTituloCliente']);
            }
            return $this->falhaHttp($status, (string) ($resposta['corpo'] ?? ''));
        }
        $corpo = json_decode($resposta['corpo'], true);
        if (!is_array($corpo)) {
            $this->ultimoErro = 'HTTP 201 sem JSON legível.';
            return new ResultadoProvedor(false, 'registro_incerto', false, null, $montado['corpo']['numeroTituloCliente']);
        }
        $qr = is_array($corpo['qrCode'] ?? null) ? $corpo['qrCode'] : [];
        $reservado = $montado['corpo']['numeroTituloCliente'];
        $devolvido = $this->texto($corpo['numero'] ?? null);
        $numero = is_string($devolvido) && preg_match('/^\d{20}$/', $devolvido) ? $devolvido : $reservado;
        return new ResultadoProvedor(
            true,
            null,
            true,
            $numero,
            $numero,
            $this->texto($corpo['linhaDigitavel'] ?? null),
            $this->texto($corpo['codigoBarraNumerico'] ?? null),
            $this->texto($qr['emv'] ?? null),
            null,
            'registrado'
        );
    }

    /**
     * Ambiente de teste do BB: simula o pagamento de um BolePix pelo Pix copia e cola.
     * Não existe em produção. O título só muda quando o sistema consulta o banco (Atualizar).
     */
    public function simularPagamentoTeste(ContextoIntegracao $contexto, string $pixCopiaCola): ResultadoProvedor
    {
        $this->ultimoErro = null;
        if ($contexto->ambiente !== AmbienteBancario::Sandbox) {
            $this->ultimoErro = 'Simular pagamento só existe no ambiente de teste do banco.';
            return new ResultadoProvedor(false, 'recusado', false);
        }
        try {
            $resposta = $this->transporte->enviar(
                'POST',
                \App\Modulos\Bancario\Catalogo\ContratosBancoDoBrasil::TESTE_PAGAR_BOLEPIX . '?' . $this->query(),
                json_encode(['pix' => $pixCopiaCola], JSON_UNESCAPED_SLASHES),
                ['Content-Type' => 'application/json']
            );
        } catch (BancarioException $e) {
            $this->ultimoErro = SanitizadorBancario::limparTexto($e->getMessage());
            return new ResultadoProvedor(false, $this->tipoDaExcecao($e), false);
        }
        if ($resposta['timeout'] !== null) {
            $this->ultimoErro = 'Sem resposta do banco (' . $resposta['timeout'] . ').';
            return new ResultadoProvedor(false, 'timeout_' . $resposta['timeout'], false);
        }
        $status = (int) $resposta['status'];
        if ($status < 200 || $status > 299) {
            return $this->falhaHttp($status, (string) ($resposta['corpo'] ?? ''));
        }
        return new ResultadoProvedor(true, null, true);
    }

    private function autorizacao(ContextoIntegracao $contexto): string
    {
        return $this->oauth->cabecalhoAutorizacao(
            $contexto->ambiente,
            $contexto->tenantRef,
            $contexto->integracaoId,
            $contexto->versaoCredencial,
            (string) ($this->configuracao['client_id'] ?? ''),
            (string) ($this->configuracao['client_secret'] ?? '')
        );
    }

    /**
     * @param array<string,int|string> $extra
     */
    private function query(array $extra = []): string
    {
        return http_build_query(['gw-dev-app-key' => $this->appKey()] + $extra);
    }

    private function appKey(): string
    {
        $chave = trim((string) ($this->configuracao['gw-dev-app-key'] ?? ''));
        // O contrato OpenAPI ainda diz 31; o portal BB hoje gera App Key com 32. Aceita as duas.
        if (!preg_match('/^[0-9A-Fa-f]{31,32}$/', $chave)) {
            throw new BancarioException('configuracao_incompleta', 'A App Key do BB tem 31 ou 32 caracteres hexadecimais (0-9, a-f). Confira em Credenciais no Portal Developers. Nenhuma cobrança foi emitida.');
        }
        return $chave;
    }

    private function convenio(): int
    {
        $valor = trim((string) ($this->configuracao['numeroConvenio'] ?? ''));
        if (!preg_match('/^\d+$/', $valor)) {
            throw new BancarioException('configuracao_incompleta', 'numeroConvenio precisa ser numérico.');
        }
        $numero = (int) $valor;
        if ($numero < 1 || $numero > 9999999) {
            throw new BancarioException('configuracao_incompleta', 'numeroConvenio está fora do intervalo do contrato.');
        }
        return $numero;
    }

    private function falhaHttp(int $status, string $corpo = ''): ResultadoProvedor
    {
        $this->ultimoErro = self::motivoDoBanco($status, $corpo);
        if ($status === 401 || $status === 403) {
            return new ResultadoProvedor(false, 'credencial', false);
        }
        if ($status === 429) {
            return new ResultadoProvedor(false, 'rate_limit', false);
        }
        return new ResultadoProvedor(false, 'recusado', false);
    }

    /**
     * Junta as mensagens que o BB devolve ({"erros":[{"codigo","mensagem"}]} ou
     * {"errors":[{"code","message"}]}) para a escola ver o motivo da recusa.
     */
    public static function motivoDoBanco(int $status, string $corpo): string
    {
        $json = json_decode($corpo, true);
        $partes = [];
        foreach (['erros', 'errors'] as $chave) {
            foreach ((is_array($json) && is_array($json[$chave] ?? null)) ? $json[$chave] : [] as $erro) {
                if (!is_array($erro)) {
                    continue;
                }
                $mensagem = trim((string) ($erro['mensagem'] ?? $erro['message'] ?? $erro['textoMensagem'] ?? ''));
                $codigo = trim((string) ($erro['codigo'] ?? $erro['code'] ?? ''));
                if ($mensagem !== '') {
                    $partes[] = ($codigo !== '' ? $codigo . ' ' : '') . $mensagem;
                }
            }
        }
        if ($partes === [] && is_array($json)) {
            $mensagem = trim((string) ($json['message'] ?? $json['error_description'] ?? $json['error'] ?? ''));
            if ($mensagem !== '') {
                $partes[] = $mensagem;
            }
        }
        $texto = 'HTTP ' . $status . ($partes === [] ? '' : ': ' . implode('; ', $partes));
        return SanitizadorBancario::limparTexto($texto);
    }

    private function tipoDaExcecao(BancarioException $e): string
    {
        if (in_array($e->codigo, ['configuracao_incompleta', 'falha_credencial', 'token_invalido', 'token_ausente', 'oauth_apenas_sandbox'], true)) {
            return 'credencial';
        }
        return 'recusado';
    }

    private function texto(mixed $valor): ?string
    {
        if (!is_string($valor) && !is_int($valor)) {
            return null;
        }
        $texto = trim((string) $valor);
        return $texto === '' ? null : $texto;
    }
}
