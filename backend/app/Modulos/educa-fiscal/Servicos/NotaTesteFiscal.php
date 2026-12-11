<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Enums\AmbienteFiscal;
use App\Modulos\EducaFiscal\Enums\TipoDocumentoFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalRepositorio;
use App\Modulos\EducaFiscal\Repositorios\WebhookFiscalRepositorio;

/**
 * Nota de teste em HOMOLOGAÇÃO, pela tela. Passa pelo mesmo caminho de qualquer nota:
 * intenção gravada → fila → EmissorServicoFiscal → Focus. Nunca usa a integração de produção.
 *
 * Formato pelo cenário do cadastro: municipal (A, ex.: NFS-e Paulistana) ou nacional (C).
 * Fontes: emitir_nfse, emitir_dps_nacional e campos.focusnfe.com.br/nfse_nacional (10/12/2026).
 */
final class NotaTesteFiscal
{
    /** Série reservada às notas de teste, longe da série 1 das notas reais. */
    public const SERIE_TESTE = 900;

    public const PREFIXO_CHAVE = 'teste:';

    public function __construct(
        private readonly EmpresaFiscalRepositorio $empresas,
        private readonly WebhookFiscalRepositorio $repositorio,
        private readonly IntencaoFiscalService $intencoes,
        private readonly ?EmissorServicoFiscal $emissor = null
    ) {
    }

    /**
     * @param array<string,mixed> $form
     * @return array{documento_id:int,referencia:string,situacao:string}
     */
    public function emitir(int $empresaId, array $form, \DateTimeImmutable $agora): array
    {
        $empresa = $this->empresa($empresaId);
        $integracaoId = self::integracaoHomologacao($empresa);
        $capacidades = is_array($empresa['cadastro']['config']['capacidades'] ?? null) ? $empresa['cadastro']['config']['capacidades'] : [];
        $cenario = CenarioNfse::doCadastro($capacidades, $empresa['crt'] === null ? null : (string) $empresa['crt']);
        if ($cenario === null) {
            throw new FiscalException('sem_nfse', 'Esta empresa não tem NFS-e ligada no cadastro da Focus.');
        }
        if ($this->repositorio->contextoNfse($integracaoId) === null) {
            // Empresa cadastrada antes de o cenário ser gravado no cadastro: grava agora, a partir do mesmo cadastro.
            $this->empresas->salvarConfiguracao($empresaId, AmbienteFiscal::Homologacao->value, 'cenario_nfse', $cenario);
        }

        // O formato segue o cenário do cadastro: A municipal (/v2/nfse), C nacional (/v2/nfsen).
        $tipo = CenarioNfse::tipo($cenario['cenario']);
        if ($tipo === TipoDocumentoFiscal::Nfse) {
            $corpo = self::corpoMunicipal($empresa, $form, $agora);
            $valor = (string) $corpo['servico']['valor_servicos'];
        } else {
            $corpo = self::corpo($empresa, $form, $agora);
            $valor = (string) $corpo['valor_servico'];
        }
        $referencia = 'teste' . $empresaId . $agora->format('ymdHis') . bin2hex(random_bytes(2));
        $documento = $this->intencoes->registrar([
            'empresa_id' => $empresaId,
            'integracao_id' => $integracaoId,
            'ambiente' => AmbienteFiscal::Homologacao->value,
            'tipo' => $tipo->value,
            'referencia' => $referencia,
            'chave_negocio' => self::PREFIXO_CHAVE . $referencia,
            'competencia' => $agora->format('Y-m'),
            'total' => $valor,
            'base_tributavel' => $valor,
            'snapshot' => $corpo,
            'agora' => $agora->format('Y-m-d H:i:s'),
        ]);
        $id = (int) $documento['id'];

        // Envia já, sem esperar o cron. Outra nota mais antiga na fila pode sair antes: é a mesma fila.
        if ($this->emissor !== null) {
            for ($i = 0; $i < 5; $i++) {
                $atual = $this->repositorio->documentoPorId($id);
                if ($atual === null || (string) $atual['situacao'] !== 'na_fila') {
                    break;
                }
                if ($this->emissor->emitirUma('tela-nota-teste', $agora) === 0) {
                    break;
                }
            }
        }
        $depois = $this->repositorio->documentoPorId($id);
        return [
            'documento_id' => $id,
            'referencia' => $referencia,
            'situacao' => (string) ($depois['situacao'] ?? 'na_fila'),
        ];
    }

    /**
     * Corpo da DPS nacional. Tudo que vem da empresa sai do cadastro; o resto, da tela.
     *
     * @param array<string,mixed> $empresa linha de EmpresaFiscalRepositorio::resumoEmpresas()
     * @param array<string,mixed> $form
     * @return array<string,mixed>
     */
    public static function corpo(array $empresa, array $form, \DateTimeImmutable $agora): array
    {
        $municipio = self::digitos($form['codigo_municipio'] ?? '');
        if (strlen($municipio) !== 7) {
            throw new FiscalException('municipio_invalido', 'Informe o código IBGE do município com 7 dígitos.');
        }
        $servico = self::digitos($form['codigo_tributacao_nacional_iss'] ?? '');
        if (strlen($servico) !== 6) {
            throw new FiscalException('servico_invalido', 'Informe o código de tributação nacional do serviço com 6 dígitos (ex.: 080101).');
        }
        $documento = self::digitos($form['documento_tomador'] ?? '');
        if (strlen($documento) !== 11 && strlen($documento) !== 14) {
            throw new FiscalException('tomador_invalido', 'Informe o CPF (11 dígitos) ou o CNPJ (14 dígitos) do tomador.');
        }
        $nome = trim((string) ($form['nome_tomador'] ?? ''));
        if ($nome === '') {
            throw new FiscalException('tomador_invalido', 'Informe o nome do tomador.');
        }
        $descricao = trim((string) ($form['descricao'] ?? ''));
        if ($descricao === '') {
            $descricao = 'Nota de teste em homologação.';
        }
        $valor = self::valor((string) ($form['valor'] ?? '1,00'));
        $regime = CenarioNfse::regime($empresa['crt'] === null ? null : (string) $empresa['crt']);

        $corpo = [
            'data_emissao' => $agora->format('Y-m-d\TH:i:sP'),
            'serie_dps' => self::SERIE_TESTE,
            'numero_dps' => (int) $agora->format('ymdHis'),
            'data_competencia' => $agora->format('Y-m-d'),
            'emitente_dps' => '1',
            'codigo_municipio_emissora' => (int) $municipio,
            'cnpj_prestador' => (string) $empresa['cnpj'],
            'inscricao_municipal_prestador' => self::digitos($empresa['inscricao_municipal'] ?? ''),
            'codigo_opcao_simples_nacional' => match ($regime) {
                'mei' => '2',
                'simples_nacional' => '3',
                default => '1',
            },
            'regime_tributario_simples_nacional' => $regime === 'simples_nacional' ? '1' : null,
            'regime_especial_tributacao' => '0',
            strlen($documento) === 11 ? 'cpf_tomador' : 'cnpj_tomador' => $documento,
            'razao_social_tomador' => mb_substr($nome, 0, 150),
            'email_tomador' => self::email($form['email_tomador'] ?? ''),
            'codigo_municipio_prestacao' => $municipio,
            'codigo_tributacao_nacional_iss' => $servico,
            'codigo_tributacao_municipal_iss' => self::opcional($form['codigo_tributacao_municipal_iss'] ?? '', 3),
            'codigo_nbs' => self::opcional($form['codigo_nbs'] ?? '', 9),
            'descricao_servico' => mb_substr($descricao, 0, 1000),
            'valor_servico' => $valor,
            'tributacao_iss' => '1',
            'tipo_retencao_iss' => '1',
        ] + self::reforma($form);
        return CorpoNfseNacional::montar($corpo);
    }

    /**
     * Corpo da NFS-e municipal (cenário A, sistema da própria prefeitura, ex.: NFS-e Paulistana).
     * Prestador e regime saem do cadastro; código do serviço e município, da tela.
     *
     * @param array<string,mixed> $empresa linha de EmpresaFiscalRepositorio::resumoEmpresas()
     * @param array<string,mixed> $form
     * @return array<string,mixed>
     */
    public static function corpoMunicipal(array $empresa, array $form, \DateTimeImmutable $agora): array
    {
        $municipio = self::digitos($form['codigo_municipio'] ?? '');
        if (strlen($municipio) !== 7) {
            throw new FiscalException('municipio_invalido', 'Informe o código IBGE do município com 7 dígitos.');
        }
        $inscricao = self::digitos($empresa['inscricao_municipal'] ?? '');
        if ($inscricao === '') {
            throw new FiscalException('sem_inscricao_municipal', 'A NFS-e municipal exige a inscrição municipal (em São Paulo, o CCM). Preencha no cadastro da empresa e envie à Focus.');
        }
        $servico = trim((string) ($form['codigo_servico_municipal'] ?? ''));
        if ($servico === '' || !preg_match('/^[0-9.]{1,10}$/', $servico)) {
            throw new FiscalException('servico_invalido', 'Informe o código do serviço na prefeitura (em São Paulo, 5 dígitos).');
        }
        $documento = self::digitos($form['documento_tomador'] ?? '');
        if (strlen($documento) !== 11 && strlen($documento) !== 14) {
            throw new FiscalException('tomador_invalido', 'Informe o CPF (11 dígitos) ou o CNPJ (14 dígitos) do tomador.');
        }
        $nome = trim((string) ($form['nome_tomador'] ?? ''));
        if ($nome === '') {
            throw new FiscalException('tomador_invalido', 'Informe o nome do tomador.');
        }
        $descricao = trim((string) ($form['descricao'] ?? ''));
        $aliquota = trim(str_replace(',', '.', (string) ($form['aliquota_iss'] ?? '')));
        if ($aliquota !== '' && preg_match('/^\d{1,2}(\.\d{1,2})?$/', $aliquota)) {
            $aliquota = number_format((float) $aliquota, 2, '.', '');
        }
        $regime = CenarioNfse::regime($empresa['crt'] === null ? null : (string) $empresa['crt']);
        $valorServicos = self::valor((string) ($form['valor'] ?? '1,00'));
        $raiz = [];
        $reforma = [];
        if ((string) ($form['layout_reforma'] ?? '') === '1') {
            // Layout da reforma no sistema da prefeitura (guia da Focus para São Paulo): indicadores na raiz;
            // no serviço, NBS, cIndOp, cClassTrib, valor final cobrado e IPI são obrigatórios.
            // O CST (ibs_cbs_situacao_tributaria) não faz parte desse layout: o guia e o exemplo do suporte não o trazem.
            $raiz = [
                'finalidade_emissao' => '0',
                'consumidor_final' => '1',
                'indicador_destinatario' => '0',
                'exigibilidade_suspensa' => '0',
            ];
            $classificacao = self::opcional($form['ibs_cbs_classificacao_tributaria'] ?? '', 6);
            $nbs = self::opcional($form['codigo_nbs'] ?? '', 9);
            $indicador = self::opcional($form['codigo_indicador_operacao'] ?? '', 6);
            if ($classificacao === null || $nbs === null || $indicador === null) {
                throw new FiscalException('reforma_incompleta', 'No layout da reforma da prefeitura, a classificação tributária (cClassTrib, 6 dígitos), o código NBS (9 dígitos) e o indicador de operação (cIndOp, 6 dígitos) são obrigatórios.');
            }
            $reforma = [
                'ibs_cbs_classificacao_tributaria' => $classificacao,
                'codigo_indicador_operacao' => $indicador,
                'codigo_nbs' => $nbs,
                'valor_final_cobrado' => $valorServicos,
                'valor_ipi' => '0.00',
            ];
        }

        return CorpoNfseMunicipal::montar([
            'data_emissao' => $agora->format('Y-m-d\TH:i:sP'),
            'natureza_operacao' => '1',
            'optante_simples_nacional' => $regime !== null,
            'prestador' => ['cnpj' => (string) $empresa['cnpj'], 'inscricao_municipal' => $inscricao, 'codigo_municipio' => $municipio],
            'tomador' => [
                strlen($documento) === 11 ? 'cpf' : 'cnpj' => $documento,
                'razao_social' => mb_substr($nome, 0, 115),
                'email' => self::email($form['email_tomador'] ?? '') ?? '',
            ],
            'servico' => [
                'valor_servicos' => $valorServicos,
                'iss_retido' => false,
                'item_lista_servico' => str_replace('.', '', $servico),
                'discriminacao' => mb_substr($descricao !== '' ? $descricao : 'Nota de teste em homologação.', 0, 2000),
                'codigo_municipio' => $municipio,
                'aliquota' => $aliquota,
            ] + $reforma,
        ] + $raiz);
    }

    /**
     * Cenário que a tela vai usar para a empresa: 'A' municipal, 'C' nacional, null sem NFS-e.
     *
     * @param array<string,mixed> $empresa
     */
    public static function cenarioDaEmpresa(array $empresa): ?string
    {
        $capacidades = is_array($empresa['cadastro']['config']['capacidades'] ?? null) ? $empresa['cadastro']['config']['capacidades'] : [];
        return CenarioNfse::doCadastro($capacidades, $empresa['crt'] === null ? null : (string) $empresa['crt'])['cenario'] ?? null;
    }

    /**
     * Campos da reforma (layout NT-009). Em homologação são obrigatórios: finalidade, consumidor final,
     * indicador de destinatário (filho de infDPS, antes de serv), CST e classificação do IBS/CBS.
     * O indicador de operação (cIndOp) é opcional.
     * Fonte: campos.focusnfe.com.br/nfse_nacional_homologacao/EmissaoDPSXml.html (10/12/2026).
     *
     * @param array<string,mixed> $form
     * @return array<string,string>
     */
    public static function reforma(array $form): array
    {
        $cst = self::opcional($form['ibs_cbs_situacao_tributaria'] ?? '', 3);
        $classificacao = self::opcional($form['ibs_cbs_classificacao_tributaria'] ?? '', 6);
        if ($cst === null || $classificacao === null) {
            throw new FiscalException('reforma_incompleta', 'Informe o CST do IBS/CBS (3 dígitos) e a classificação tributária (6 dígitos). São obrigatórios no layout da reforma.');
        }
        $saida = [
            'finalidade_emissao' => '0',
            'consumidor_final' => '1',
            'indicador_destinatario' => '0',
            'ibs_cbs_situacao_tributaria' => $cst,
            'ibs_cbs_classificacao_tributaria' => $classificacao,
        ];
        $indicador = self::opcional($form['codigo_indicador_operacao'] ?? '', 6);
        if ($indicador !== null) {
            $saida['codigo_indicador_operacao'] = $indicador;
        }
        return $saida;
    }

    /**
     * Integração de homologação com token. A de produção nunca é usada aqui.
     *
     * @param array<string,mixed> $empresa
     */
    public static function integracaoHomologacao(array $empresa): int
    {
        foreach ($empresa['integracoes'] ?? [] as $integracao) {
            if ((string) ($integracao['ambiente'] ?? '') === AmbienteFiscal::Homologacao->value && !empty($integracao['tem_token'])) {
                return (int) $integracao['id'];
            }
        }
        throw new FiscalException('sem_homologacao', 'A empresa não tem token de homologação. Atualize o cadastro na Focus.');
    }

    /** @return array<string,mixed> */
    private function empresa(int $empresaId): array
    {
        foreach ($this->empresas->resumoEmpresas() as $empresa) {
            if ((int) $empresa['id'] === $empresaId) {
                return $empresa;
            }
        }
        throw new FiscalException('empresa_ausente', 'Empresa fiscal não encontrada.');
    }

    private static function valor(string $texto): string
    {
        $texto = trim(str_replace(['R$', ' '], '', $texto));
        if (preg_match('/^\d{1,3}(\.\d{3})*,\d{2}$/', $texto) || preg_match('/^\d+,\d{2}$/', $texto)) {
            $texto = str_replace(['.', ','], ['', '.'], $texto);
        } elseif (preg_match('/^\d+$/', $texto)) {
            $texto .= '.00';
        }
        $valor = DinheiroFiscal::normalizar($texto);
        if ((float) $valor <= 0 || (float) $valor > 1000) {
            throw new FiscalException('valor_invalido', 'Na nota de teste use um valor entre R$ 0,01 e R$ 1.000,00.');
        }
        return $valor;
    }

    private static function digitos(mixed $valor): string
    {
        return preg_replace('/\D/', '', (string) $valor) ?? '';
    }

    private static function opcional(mixed $valor, int $tamanho): ?string
    {
        $texto = self::digitos($valor);
        if ($texto === '') {
            return null;
        }
        if (strlen($texto) !== $tamanho) {
            throw new FiscalException('campo_invalido', 'Um dos códigos opcionais está com o tamanho errado (esperado: ' . $tamanho . ' dígitos).');
        }
        return $texto;
    }

    private static function email(mixed $valor): ?string
    {
        $texto = trim((string) $valor);
        if ($texto === '') {
            return null;
        }
        if (!filter_var($texto, FILTER_VALIDATE_EMAIL)) {
            throw new FiscalException('email_invalido', 'O e-mail do tomador está inválido.');
        }
        return mb_substr($texto, 0, 80);
    }
}
