<?php

namespace App\Modulos\EducaFiscal\Infra;

use App\Modulos\EducaFiscal\Enums\AmbienteFiscal;
use App\Modulos\EducaFiscal\Enums\TipoDocumentoFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Servicos\ReferenciaFiscal;
use App\Modulos\EducaFiscal\Seguranca\SanitizadorFiscal;

/**
 * Cliente da API de empresas e da consulta de CNPJ.
 * Empresas: somente https://api.focusnfe.com.br/v2 (OpenAPI sem host de homologação).
     * Consulta de CNPJ e de documento: GET, sem emitir nota.
 * Fontes em 04/12/2026: criar_empresa.md, consultar_cnpj.md, consultar_nfse.md,
 * consultar_nfse_nacional.md, consultar_nfe.md, consultar_nfce.md.
 */
final class ClienteFocus
{
    private const HOST_PRODUCAO = 'https://api.focusnfe.com.br';
    private const HOST_HOMOLOGACAO = 'https://homologacao.focusnfe.com.br';

    public function __construct(private readonly TransporteHttpFiscal $transporte)
    {
    }

    /** @return array<string,mixed> */
    public function testarAcesso(string $token, string $cnpj): array
    {
        return $this->consultarCnpj($token, $cnpj, AmbienteFiscal::Homologacao);
    }

    /** @return array<string,mixed> */
    public function consultarCnpj(string $token, string $cnpj, AmbienteFiscal $ambiente): array
    {
        $cnpj = strtoupper(trim($cnpj));
        if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj)) {
            throw new FiscalException('cnpj_invalido', 'O CNPJ da Focus tem 14 posições, sem pontuação.');
        }
        $host = $ambiente === AmbienteFiscal::Producao ? self::HOST_PRODUCAO : self::HOST_HOMOLOGACAO;
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'GET',
            'url' => $host . '/v2/cnpjs/' . rawurlencode($cnpj),
            'token' => $token,
        ]), false, $token);
    }

    /**
     * Consulta a mesma referência. Não cria nota.
     * Fontes em 04/12/2026: consultar_nfse.md, consultar_nfse_nacional.md, consultar_nfe.md, consultar_nfce.md.
     *
     * @return array<string,mixed>
     */
    public function consultarDocumento(string $token, AmbienteFiscal $ambiente, TipoDocumentoFiscal $tipo, string $referencia): array
    {
        $referencia = ReferenciaFiscal::validar($referencia);
        $host = $ambiente === AmbienteFiscal::Producao ? self::HOST_PRODUCAO : self::HOST_HOMOLOGACAO;
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'GET',
            'url' => $host . '/v2/' . $tipo->value . '/' . rawurlencode($referencia),
            'token' => $token,
        ]), false, $token);
    }

    /**
     * Aceita a nota para processamento. 201 na municipal e 202 na nacional não significam autorização.
     * Fontes em 04/12/2026: emitir_nfse.md e emitir_dps_nacional.md.
     *
     * @param array<string,mixed> $corpo
     * @return array<string,mixed>
     */
    public function emitirServico(string $token, AmbienteFiscal $ambiente, TipoDocumentoFiscal $tipo, string $referencia, array $corpo): array
    {
        if (!in_array($tipo, [TipoDocumentoFiscal::Nfse, TipoDocumentoFiscal::Nfsen], true)) {
            throw new FiscalException('emissao_nao_habilitada', 'Nesta fase só há emissão de NFS-e municipal ou nacional.');
        }
        $referencia = ReferenciaFiscal::validar($referencia);
        $host = $ambiente === AmbienteFiscal::Producao ? self::HOST_PRODUCAO : self::HOST_HOMOLOGACAO;
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'POST',
            'url' => $host . '/v2/' . $tipo->value . '?ref=' . rawurlencode($referencia),
            'token' => $token,
            'corpo' => $corpo,
        ]), false, $token);
    }

    /**
     * Cancela a mesma referência. Fontes em 04/12/2026: cancelar_nfse.md e cancelar_nfse_nacional.md.
     *
     * @return array<string,mixed>
     */
    public function cancelarServico(string $token, AmbienteFiscal $ambiente, TipoDocumentoFiscal $tipo, string $referencia, ?string $justificativa): array
    {
        if (!in_array($tipo, [TipoDocumentoFiscal::Nfse, TipoDocumentoFiscal::Nfsen], true)) {
            throw new FiscalException('cancelamento_nao_habilitado', 'Nesta fase só há cancelamento de NFS-e municipal ou nacional.');
        }
        $referencia = ReferenciaFiscal::validar($referencia);
        $host = $ambiente === AmbienteFiscal::Producao ? self::HOST_PRODUCAO : self::HOST_HOMOLOGACAO;
        $pedido = [
            'metodo' => 'DELETE',
            'url' => $host . '/v2/' . $tipo->value . '/' . rawurlencode($referencia),
            'token' => $token,
        ];
        if ($justificativa !== null && $justificativa !== '') {
            $pedido['corpo'] = ['justificativa' => $justificativa];
        }
        return $this->interpretar($this->transporte->enviar($pedido), false, $token);
    }

    /**
     * NF-e, modelo 55. 202 segue em processamento; status autorizado fecha a nota.
     * Fonte em 04/12/2026: operacoes-disponiveis-na-api.md e emitir_nfe.md.
     *
     * @param array<string,mixed> $corpo
     * @return array<string,mixed>
     */
    public function emitirNfe(string $token, AmbienteFiscal $ambiente, string $referencia, array $corpo): array
    {
        $bruto = $this->transporte->enviar([
            'metodo' => 'POST',
            'url' => $this->host($ambiente) . '/v2/' . TipoDocumentoFiscal::Nfe->value . '?ref=' . rawurlencode(ReferenciaFiscal::validar($referencia)),
            'token' => $token,
            'corpo' => $corpo,
        ]);
        $json = $this->interpretar($bruto, false, $token);
        $json['_http'] = (int) $bruto['status'];
        return $json;
    }

    /** @return array<string,mixed> */
    public function cancelarNfe(string $token, AmbienteFiscal $ambiente, string $referencia, string $justificativa): array
    {
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'DELETE',
            'url' => $this->host($ambiente) . '/v2/' . TipoDocumentoFiscal::Nfe->value . '/' . rawurlencode(ReferenciaFiscal::validar($referencia)),
            'token' => $token,
            'corpo' => ['justificativa' => $justificativa],
        ]), false, $token);
    }

    /** @return array<string,mixed> */
    public function corrigirNfe(string $token, AmbienteFiscal $ambiente, string $referencia, string $correcao): array
    {
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'POST',
            'url' => $this->host($ambiente) . '/v2/' . TipoDocumentoFiscal::Nfe->value . '/' . rawurlencode(ReferenciaFiscal::validar($referencia)) . '/carta_correcao',
            'token' => $token,
            'corpo' => ['correcao' => $correcao],
        ]), false, $token);
    }

    /**
     * Descarta numeração que não virou nota. Não cancela NF-e autorizada.
     *
     * @param array<string,mixed> $corpo
     * @return array<string,mixed>
     */
    public function inutilizarNfe(string $token, AmbienteFiscal $ambiente, array $corpo): array
    {
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'POST',
            'url' => $this->host($ambiente) . '/v2/' . TipoDocumentoFiscal::Nfe->value . '/inutilizacao',
            'token' => $token,
            'corpo' => $corpo,
        ]), false, $token);
    }

    /**
     * NFC-e, modelo 65. A resposta é síncrona. Fonte em 04/12/2026: emitir_nfce.md.
     *
     * @param array<string,mixed> $corpo
     * @return array<string,mixed>
     */
    public function emitirNfce(string $token, AmbienteFiscal $ambiente, string $referencia, array $corpo, bool $offline = false): array
    {
        $query = 'ref=' . rawurlencode(ReferenciaFiscal::validar($referencia));
        if ($offline) {
            $query .= '&forma_emissao=offline';
        }
        $bruto = $this->transporte->enviar([
            'metodo' => 'POST',
            'url' => $this->host($ambiente) . '/v2/' . TipoDocumentoFiscal::Nfce->value . '?' . $query,
            'token' => $token,
            'corpo' => $corpo,
        ]);
        $json = $this->interpretar($bruto, false, $token);
        $json['_http'] = (int) $bruto['status'];
        return $json;
    }

    /** @return array<string,mixed> */
    public function cancelarNfce(string $token, AmbienteFiscal $ambiente, string $referencia, string $justificativa): array
    {
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'DELETE',
            'url' => $this->host($ambiente) . '/v2/' . TipoDocumentoFiscal::Nfce->value . '/' . rawurlencode(ReferenciaFiscal::validar($referencia)),
            'token' => $token,
            'corpo' => ['justificativa' => $justificativa],
        ]), false, $token);
    }

    /** @param array<string,mixed> $corpo @return array<string,mixed> */
    public function inutilizarNfce(string $token, AmbienteFiscal $ambiente, array $corpo): array
    {
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'POST',
            'url' => $this->host($ambiente) . '/v2/' . TipoDocumentoFiscal::Nfce->value . '/inutilizacao',
            'token' => $token,
            'corpo' => $corpo,
        ]), false, $token);
    }

    private function host(AmbienteFiscal $ambiente): string
    {
        return $ambiente === AmbienteFiscal::Producao ? self::HOST_PRODUCAO : self::HOST_HOMOLOGACAO;
    }

    /**
     * @param array<string,mixed> $corpo
     * @return array<string,mixed>
     */
    public function criarEmpresa(string $token, array $corpo, bool $dryRun = true): array
    {
        if (!$dryRun) {
            throw new FiscalException('dry_run_obrigatorio', 'Nesta fase a empresa só pode ser simulada com dry_run=1.');
        }
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'POST',
            'url' => self::HOST_PRODUCAO . '/v2/empresas?dry_run=1',
            'token' => $token,
            'corpo' => $corpo,
        ]), false, $token);
    }

    /**
     * Cadastro real da empresa (sem dry_run). Usa o token de revenda da conta Focus.
     * Devolve os tokens da empresa em separado; a resposta vem saneada.
     * Fonte: https://doc.focusnfe.com.br/reference/criar_empresa.md
     *
     * @param array<string,mixed> $corpo
     * @return array{id:int,token_homologacao:?string,token_producao:?string,resposta:array<string,mixed>}
     */
    public function cadastrarEmpresa(string $tokenRevenda, array $corpo): array
    {
        return $this->empresaComTokens($this->transporte->enviar([
            'metodo' => 'POST',
            'url' => self::HOST_PRODUCAO . '/v2/empresas',
            'token' => $tokenRevenda,
            'corpo' => $corpo,
            'cadastro_real' => true,
        ]), $tokenRevenda);
    }

    /**
     * Atualização real (troca de certificado, dados, CSC). Fonte: alterar_empresa.md
     *
     * @param array<string,mixed> $corpo
     * @return array{id:int,token_homologacao:?string,token_producao:?string,resposta:array<string,mixed>}
     */
    public function atualizarCadastroEmpresa(string $tokenRevenda, int $id, array $corpo): array
    {
        if ($id <= 0) {
            throw new FiscalException('empresa_id_invalido', 'O id da empresa na Focus é inválido.');
        }
        return $this->empresaComTokens($this->transporte->enviar([
            'metodo' => 'PUT',
            'url' => self::HOST_PRODUCAO . '/v2/empresas/' . $id,
            'token' => $tokenRevenda,
            'corpo' => $corpo,
            'cadastro_real' => true,
        ]), $tokenRevenda);
    }

    /**
     * @param array{status:int,bruto:string} $bruto
     * @return array{id:int,token_homologacao:?string,token_producao:?string,resposta:array<string,mixed>}
     */
    private function empresaComTokens(array $bruto, string $tokenRevenda): array
    {
        $limpo = $this->interpretar($bruto, false, $tokenRevenda);
        $json = json_decode((string) $bruto['bruto'], true);
        $json = is_array($json) ? $json : [];
        $id = (int) ($json['id'] ?? 0);
        if ($id <= 0) {
            throw new FiscalException('resposta_invalida', 'A Focus não devolveu o id da empresa.');
        }
        $token = static function (mixed $valor): ?string {
            $valor = is_string($valor) ? trim($valor) : '';
            return $valor !== '' && preg_match('/^[A-Za-z0-9]{8,128}$/', $valor) ? $valor : null;
        };
        return [
            'id' => $id,
            'token_homologacao' => $token($json['token_homologacao'] ?? null),
            'token_producao' => $token($json['token_producao'] ?? null),
            'resposta' => $limpo,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function listarEmpresas(string $token, ?string $cnpj = null, int $offset = 0): array
    {
        if ($offset < 0) {
            throw new FiscalException('offset_invalido', 'O offset da listagem não pode ser negativo.');
        }
        $query = ['offset' => (string) $offset];
        if ($cnpj !== null && $cnpj !== '') {
            $cnpj = strtoupper(trim($cnpj));
            if (!preg_match('/^[A-Z0-9]{12}[0-9]{2}$/', $cnpj)) {
                throw new FiscalException('cnpj_invalido', 'O CNPJ da Focus tem 14 posições, sem pontuação.');
            }
            $query['cnpj'] = $cnpj;
        }
        $resposta = $this->interpretar($this->transporte->enviar([
            'metodo' => 'GET',
            'url' => self::HOST_PRODUCAO . '/v2/empresas?' . http_build_query($query),
            'token' => $token,
        ]), true, $token);
        if (!array_is_list($resposta)) {
            throw new FiscalException('resposta_invalida', 'A listagem de empresas não veio como lista.');
        }
        /** @var list<array<string,mixed>> $resposta */
        return $resposta;
    }

    /** @return array<string,mixed> */
    public function consultarEmpresa(string $token, int $id): array
    {
        if ($id <= 0) {
            throw new FiscalException('empresa_id_invalido', 'O id da empresa na Focus é inválido.');
        }
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'GET',
            'url' => self::HOST_PRODUCAO . '/v2/empresas/' . $id,
            'token' => $token,
        ]), false, $token);
    }

    /**
     * @param array<string,mixed> $corpo
     * @return array<string,mixed>
     */
    public function atualizarEmpresa(string $token, int $id, array $corpo, bool $dryRun = true): array
    {
        if ($id <= 0) {
            throw new FiscalException('empresa_id_invalido', 'O id da empresa na Focus é inválido.');
        }
        if (!$dryRun) {
            throw new FiscalException('dry_run_obrigatorio', 'Nesta fase a alteração da empresa só pode ser simulada com dry_run=1.');
        }
        return $this->interpretar($this->transporte->enviar([
            'metodo' => 'PUT',
            'url' => self::HOST_PRODUCAO . '/v2/empresas/' . $id . '?dry_run=1',
            'token' => $token,
            'corpo' => $corpo,
        ]), false, $token);
    }

    /**
     * @param array{status:int,bruto:string} $resposta
     * @return array<string,mixed>
     */
    private function interpretar(array $resposta, bool $aceitaLista = false, string $token = ''): array
    {
        $status = (int) $resposta['status'];
        $bruto = (string) $resposta['bruto'];
        $json = json_decode($bruto, true);
        if ($status === 401) {
            throw new FiscalException('nao_autorizado', 'A Focus recusou o token.');
        }
        if ($status === 404) {
            throw new FiscalException('nao_encontrado', 'A Focus não encontrou o recurso.');
        }
        if ($json === null && trim($bruto) !== '' && trim($bruto) !== 'null') {
            throw new FiscalException('resposta_invalida', 'A Focus não devolveu JSON. HTTP ' . $status . '.');
        }
        if (!is_array($json)) {
            $json = [];
        }
        if ($status === 429) {
            throw new FiscalException('limite_provedor', 'A Focus limitou as chamadas. HTTP 429.');
        }
        if ($status >= 500) {
            throw new FiscalException('falha_provedor', 'A Focus falhou ao processar. HTTP ' . $status . '.');
        }
        if ($status >= 400) {
            $limpo = SanitizadorFiscal::limpar($json);
            $mensagem = (string) ($limpo['mensagem'] ?? 'A Focus recusou a requisição.');
            if ($token !== '') {
                $mensagem = str_replace($token, '[redigido]', $mensagem);
            }
            throw new FiscalException('rejeitado_provedor', $mensagem . ' HTTP ' . $status . '.');
        }
        if ($status < 200 || $status >= 300) {
            throw new FiscalException('resposta_inesperada', 'HTTP ' . $status . ' sem sucesso na Focus.');
        }
        $ehLista = array_is_list($json) && $json !== [];
        if ($aceitaLista) {
            if (!$ehLista && $json !== []) {
                throw new FiscalException('resposta_invalida', 'A listagem de empresas não veio como lista.');
            }
            return array_map(
                static fn (mixed $item): mixed => is_array($item) ? SanitizadorFiscal::limpar($item) : $item,
                $json
            );
        }
        if ($ehLista) {
            throw new FiscalException('resposta_invalida', 'A Focus devolveu uma lista onde se esperava um objeto.');
        }
        return SanitizadorFiscal::limpar($json);
    }
}
