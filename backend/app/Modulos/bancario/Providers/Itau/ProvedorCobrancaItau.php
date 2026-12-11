<?php

namespace App\Modulos\Bancario\Providers\Itau;

use App\Modulos\Bancario\Catalogo\ContratosItau;
use App\Modulos\Bancario\Contracts\CacheTokenBancario;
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
use App\Modulos\Bancario\Seguranca\SanitizadorBancario;

/**
 * Boleto e boleto com Pix (bolecode) pela API do Itaú: registrar, consultar e baixar.
 * Nosso número de 8 dígitos: versão × 10.000.000 + id da origem.
 */
final class ProvedorCobrancaItau implements ProvedorCobrancaApi
{
    private readonly DescritorItau $descritor;
    private ?PagadorBoleto $pagador = null;
    private ?string $ultimoErro = null;

    /** @param array<string,string> $configuracao */
    public function __construct(
        private readonly array $configuracao,
        private readonly TransporteApiBancario $transporte,
        private readonly ?CacheTokenBancario $cache = null,
        private readonly MontadorRegistroItau $montador = new MontadorRegistroItau(),
        private readonly ?\Closure $hoje = null
    ) {
        $this->descritor = new DescritorItau();
    }

    public function codigo(): string
    {
        return 'itau';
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
        try {
            $this->token($contexto);
        } catch (BancarioException $e) {
            $this->ultimoErro = SanitizadorBancario::limparTexto($e->getMessage());
            return new ResultadoProvedor(false, 'credencial', false);
        }
        return new ResultadoProvedor(true, null, false, null, null, null, null, null, null, 'token_ok');
    }

    public function comPagador(PagadorBoleto $pagador): ProvedorCobrancaApi
    {
        $novo = new self($this->configuracao, $this->transporte, $this->cache, $this->montador, $this->hoje);
        $novo->pagador = $pagador;
        return $novo;
    }

    public function temPagador(): bool
    {
        return $this->pagador instanceof PagadorBoleto;
    }

    public function ultimoErro(): ?string
    {
        return $this->ultimoErro;
    }

    public function numeroConvenio(): string
    {
        return preg_replace('/\D+/', '', (string) ($this->configuracao['idBeneficiario'] ?? '')) ?? '';
    }

    public function nossoNumeroDe(int $versao, int $origemId): ?string
    {
        $sequencia = $versao * 10000000 + $origemId;
        if ($versao < 1 || $origemId < 1 || $origemId >= 10000000 || $sequencia > 99999999) {
            return null;
        }
        return str_pad((string) $sequencia, 8, '0', STR_PAD_LEFT);
    }

    public function nossoNumeroValido(string $nossoNumero): bool
    {
        return (bool) preg_match('/^\d{8}$/', $nossoNumero);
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
        $lido = $this->consultar($contexto, $chaveIdempotencia);
        if (isset($lido['erro'])) {
            return new ResultadoProvedor(false, $lido['erro'], false);
        }
        $i = $lido['individual'];
        return new ResultadoProvedor(
            true,
            null,
            true,
            $chaveIdempotencia,
            $chaveIdempotencia,
            self::texto($i['numero_linha_digitavel'] ?? null),
            self::texto($i['codigo_barras'] ?? null),
            self::texto($lido['qrcode']['emv'] ?? null),
            null,
            'consultado'
        );
    }

    public function detalhar(ContextoIntegracao $contexto, string $nossoNumero): DetalheBoletoConsultado
    {
        $lido = $this->consultar($contexto, $nossoNumero);
        if (isset($lido['erro'])) {
            return new DetalheBoletoConsultado(false, null, null, $lido['erro']);
        }
        $i = $lido['individual'];
        $situacao = self::situacao($lido['dado'], $i);
        [$valorPago, $dataPago] = self::pagamento($lido['dado'], $i);
        $registrado = [];
        $valor = self::decimal($i['valor_titulo'] ?? null);
        if ($valor !== null) {
            $registrado['valor_original'] = $valor;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', (string) ($i['data_vencimento'] ?? ''))) {
            $registrado['data_vencimento'] = substr((string) $i['data_vencimento'], 0, 10);
        }
        return new DetalheBoletoConsultado(true, $valorPago ?? '0.00', $situacao, null, $dataPago, $registrado);
    }

    public function alterarBoleto(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor
    {
        throw new BancarioException('comunicacao_indisponivel', 'Alteração de boleto fica fora desta fase. Nenhuma cobrança nova foi emitida.');
    }

    public function baixarBoleto(ContextoIntegracao $contexto, string $idExterno): ResultadoProvedor
    {
        $this->ultimoErro = null;
        if (!$this->nossoNumeroValido($idExterno)) {
            $this->ultimoErro = 'Boleto sem o nosso número do Itaú (8 dígitos).';
            return new ResultadoProvedor(false, 'consulta_sem_identificador', false);
        }
        try {
            $id = MontadorRegistroItau::idBeneficiario($this->configuracao) . MontadorRegistroItau::carteira($this->configuracao) . $idExterno;
            $resposta = $this->transporte->enviar('PATCH', ContratosItau::boletos($contexto->ambiente) . '/boletos/' . $id . '/baixa', '{}', $this->cabecalhos($contexto));
        } catch (BancarioException $e) {
            $this->ultimoErro = SanitizadorBancario::limparTexto($e->getMessage());
            return new ResultadoProvedor(false, 'credencial', false);
        }
        if ($resposta['timeout'] !== null) {
            $this->ultimoErro = 'Sem resposta do banco (' . $resposta['timeout'] . ').';
            return new ResultadoProvedor(false, 'timeout_' . $resposta['timeout'], false, $idExterno, $idExterno);
        }
        $status = (int) $resposta['status'];
        if ($status < 200 || $status > 299) {
            return $this->falhaHttp($status, (string) $resposta['corpo']);
        }
        return new ResultadoProvedor(true, null, true, $idExterno, $idExterno, null, null, null, null, 'baixado');
    }

    private function registrar(ContextoIntegracao $contexto, PedidoEmissao $pedido, bool $pix): ResultadoProvedor
    {
        $this->ultimoErro = null;
        if (!$this->pagador instanceof PagadorBoleto) {
            return new ResultadoProvedor(false, 'recusado', false);
        }
        $nosso = $this->nossoNumeroDe($pedido->versao, $pedido->origemId);
        if ($nosso === null) {
            $this->ultimoErro = 'A parcela não cabe no nosso número de 8 dígitos do Itaú.';
            return new ResultadoProvedor(false, 'recusado', false);
        }
        try {
            $corpo = $this->montador->montar($pedido, $this->pagador, $this->configuracao, $pix, $nosso, $this->hoje !== null ? ($this->hoje)() : date('Y-m-d'));
            $url = $pix ? ContratosItau::bolecode($contexto->ambiente) . '/boletos-pix' : ContratosItau::boletos($contexto->ambiente) . '/boletos';
            $resposta = $this->transporte->enviar('POST', $url, (string) json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $this->cabecalhos($contexto) + ($pix ? ['auth' => $this->ultimoBearer] : []));
        } catch (BancarioException $e) {
            $this->ultimoErro = SanitizadorBancario::limparTexto($e->getMessage());
            return new ResultadoProvedor(false, $e->codigo === 'host_recusado' ? 'host_recusado' : 'credencial', false);
        }
        if ($resposta['timeout'] !== null) {
            $this->ultimoErro = 'Sem resposta do banco (' . $resposta['timeout'] . ').';
            return new ResultadoProvedor(false, 'timeout_' . $resposta['timeout'], false, null, $nosso);
        }
        $status = (int) $resposta['status'];
        if ($status >= 500) {
            $this->ultimoErro = self::motivoDoBanco($status, (string) $resposta['corpo']);
            return new ResultadoProvedor(false, 'registro_incerto', false, null, $nosso);
        }
        if ($status < 200 || $status > 299) {
            return $this->falhaHttp($status, (string) $resposta['corpo']);
        }
        $json = json_decode((string) $resposta['corpo'], true);
        if (!is_array($json)) {
            $this->ultimoErro = 'HTTP ' . $status . ' sem JSON legível.';
            return new ResultadoProvedor(false, 'registro_incerto', false, null, $nosso);
        }
        $data = is_array($json['data'] ?? null) ? $json['data'] : $json;
        $individual = self::primeiro($data['dado_boleto']['dados_individuais_boleto'] ?? []);
        $devolvido = self::texto($individual['numero_nosso_numero'] ?? null);
        $numero = $devolvido !== null && $this->nossoNumeroValido($devolvido) ? $devolvido : $nosso;
        return new ResultadoProvedor(
            true,
            null,
            true,
            $numero,
            $numero,
            self::texto($individual['numero_linha_digitavel'] ?? null),
            self::texto($individual['codigo_barras'] ?? null),
            self::texto($data['dados_qrcode']['emv'] ?? null),
            null,
            'registrado'
        );
    }

    /** @return array{erro?:string,dado?:array<string,mixed>,individual?:array<string,mixed>,qrcode?:array<string,mixed>} */
    private function consultar(ContextoIntegracao $contexto, string $nossoNumero): array
    {
        if (!$this->nossoNumeroValido($nossoNumero)) {
            return ['erro' => 'consulta_sem_identificador'];
        }
        try {
            $query = http_build_query([
                'id_beneficiario' => MontadorRegistroItau::idBeneficiario($this->configuracao),
                'codigo_carteira' => MontadorRegistroItau::carteira($this->configuracao),
                'nosso_numero' => $nossoNumero,
                'view' => 'specific',
            ]);
            $resposta = $this->transporte->enviar('GET', ContratosItau::consulta($contexto->ambiente) . '/boletos?' . $query, null, $this->cabecalhos($contexto));
        } catch (BancarioException $e) {
            $this->ultimoErro = SanitizadorBancario::limparTexto($e->getMessage());
            return ['erro' => 'credencial'];
        }
        if ($resposta['timeout'] !== null) {
            return ['erro' => 'timeout_' . $resposta['timeout']];
        }
        $status = (int) $resposta['status'];
        if ($status === 404) {
            return ['erro' => 'nao_encontrado'];
        }
        if ($status !== 200) {
            $this->ultimoErro = self::motivoDoBanco($status, (string) $resposta['corpo']);
            return ['erro' => 'recusado'];
        }
        $json = json_decode((string) $resposta['corpo'], true);
        $lista = is_array($json) ? ($json['data'] ?? $json) : null;
        $item = is_array($lista) ? (isset($lista[0]) ? $lista[0] : $lista) : null;
        if (!is_array($item) || $item === []) {
            return ['erro' => 'nao_encontrado'];
        }
        $dado = is_array($item['dado_boleto'] ?? null) ? $item['dado_boleto'] : [];
        $individual = self::primeiro($dado['dados_individuais_boleto'] ?? []);
        if ($individual === []) {
            return ['erro' => 'resposta_invalida'];
        }
        return ['dado' => $dado, 'individual' => $individual, 'qrcode' => is_array($item['dados_qrcode'] ?? null) ? $item['dados_qrcode'] : []];
    }

    /**
     * Situação do Itaú na tabela do Atualizador: paga → 6, baixada → 7, o resto → 1 (em aberto).
     *
     * @param array<string,mixed> $dado @param array<string,mixed> $individual
     */
    public static function situacao(array $dado, array $individual): int
    {
        $texto = mb_strtolower((string) ($individual['situacao_geral_boleto'] ?? $individual['status_vencimento'] ?? $dado['situacao_geral_boleto'] ?? $individual['situacao'] ?? ''));
        if (str_contains($texto, 'pag') || str_contains($texto, 'liquid')) {
            return 6;
        }
        if (str_contains($texto, 'baix')) {
            return 7;
        }
        return 1;
    }

    /**
     * Valor e data do pagamento, quando o Itaú informa.
     *
     * @param array<string,mixed> $dado @param array<string,mixed> $individual
     * @return array{0:?string,1:?string}
     */
    public static function pagamento(array $dado, array $individual): array
    {
        $pag = self::primeiro($dado['pagamentos_cobranca'] ?? $individual['pagamentos_cobranca'] ?? []);
        $valor = self::decimal($pag['valor_pago_total_cobranca'] ?? $pag['valor_pago'] ?? $individual['valor_pago'] ?? null);
        $data = (string) ($pag['data_inclusao_pagamento'] ?? $pag['data_pagamento'] ?? $individual['data_pagamento'] ?? '');
        return [$valor, preg_match('/^\d{4}-\d{2}-\d{2}/', $data) ? substr($data, 0, 10) : null];
    }

    /** Junta "mensagem" e os campos recusados do erro do Itaú. */
    public static function motivoDoBanco(int $status, string $corpo): string
    {
        $json = json_decode($corpo, true);
        $partes = [];
        if (is_array($json)) {
            foreach (['mensagem', 'message', 'error_description'] as $chave) {
                if (is_string($json[$chave] ?? null) && $json[$chave] !== '') {
                    $partes[] = $json[$chave];
                    break;
                }
            }
            foreach ((array) ($json['campos'] ?? []) as $campo) {
                if (is_array($campo)) {
                    $partes[] = trim(($campo['campo'] ?? '') . ': ' . ($campo['mensagem'] ?? ''), ': ');
                }
            }
        }
        $texto = $partes !== [] ? implode('; ', $partes) : 'sem detalhe';
        return 'HTTP ' . $status . ': ' . SanitizadorBancario::limparTexto(mb_substr($texto, 0, 300));
    }

    private ?string $ultimoBearer = null;

    /** @return array<string,string> */
    private function cabecalhos(ContextoIntegracao $contexto): array
    {
        $bearer = 'Bearer ' . $this->token($contexto);
        $this->ultimoBearer = $bearer;
        return [
            'Authorization' => $bearer,
            'Content-Type' => 'application/json',
            'x-itau-apikey' => $this->clientId(),
            'x-itau-correlationID' => self::uuid(),
            'x-itau-flowID' => self::uuid(),
        ];
    }

    private function token(ContextoIntegracao $contexto): string
    {
        $clientId = $this->clientId();
        $secret = trim((string) ($this->configuracao['client_secret'] ?? ''));
        if ($secret === '') {
            throw new BancarioException('configuracao_incompleta', 'Informe o client secret do Itaú. Nenhuma cobrança foi emitida.');
        }
        if ($contexto->ambiente === AmbienteBancario::Producao
            && (trim((string) ($this->configuracao['certificado'] ?? '')) === '' || trim((string) ($this->configuracao['chave_privada'] ?? '')) === '')) {
            throw new BancarioException('configuracao_incompleta', 'Em produção o Itaú exige o certificado e a chave privada na integração. Nenhuma cobrança foi emitida.');
        }
        $chave = 'bancario:oauth:itau:' . hash('sha256', $contexto->tenantRef . '|' . $contexto->integracaoId . '|' . $contexto->versaoCredencial . '|' . $contexto->ambiente->value);
        $emCache = $this->cache?->ler($chave);
        if (is_string($emCache) && $emCache !== '') {
            return $emCache;
        }
        $resposta = $this->transporte->enviar('POST', ContratosItau::token($contexto->ambiente), http_build_query([
            'grant_type' => 'client_credentials',
            'client_id' => $clientId,
            'client_secret' => $secret,
        ]), [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'x-itau-correlationID' => self::uuid(),
            'x-itau-flowID' => self::uuid(),
        ]);
        if ($resposta['timeout'] !== null) {
            throw new BancarioException('falha_credencial', 'O Itaú não respondeu ao pedido de token. Nenhuma cobrança foi emitida.');
        }
        $json = json_decode((string) $resposta['corpo'], true);
        $token = is_array($json) ? (string) ($json['access_token'] ?? '') : '';
        if ((int) $resposta['status'] !== 200 || $token === '') {
            throw new BancarioException('falha_credencial', 'O Itaú recusou o token (' . self::motivoDoBanco((int) $resposta['status'], (string) $resposta['corpo']) . '). Nenhuma cobrança foi emitida.');
        }
        $expira = (int) ($json['expires_in'] ?? 300);
        $this->cache?->gravar($chave, $token, max(10, $expira - 30));
        return $token;
    }

    private function clientId(): string
    {
        $id = trim((string) ($this->configuracao['client_id'] ?? ''));
        if ($id === '') {
            throw new BancarioException('configuracao_incompleta', 'Informe o client id do Itaú. Nenhuma cobrança foi emitida.');
        }
        return $id;
    }

    private function falhaHttp(int $status, string $corpo): ResultadoProvedor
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

    /** @return array<string,mixed> */
    private static function primeiro(mixed $lista): array
    {
        if (!is_array($lista)) {
            return [];
        }
        $item = isset($lista[0]) ? $lista[0] : $lista;
        return is_array($item) ? $item : [];
    }

    private static function texto(mixed $valor): ?string
    {
        return is_scalar($valor) && trim((string) $valor) !== '' ? trim((string) $valor) : null;
    }

    /** Aceita 123.45, "123.45" e o formato de 17 dígitos (centavos). */
    private static function decimal(mixed $valor): ?string
    {
        if (!is_scalar($valor) || trim((string) $valor) === '') {
            return null;
        }
        $texto = trim((string) $valor);
        if (preg_match('/^\d{10,17}$/', $texto)) {
            return number_format(((int) ltrim($texto, '0')) / 100, 2, '.', '');
        }
        return is_numeric($texto) ? number_format((float) $texto, 2, '.', '') : null;
    }

    private static function uuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
