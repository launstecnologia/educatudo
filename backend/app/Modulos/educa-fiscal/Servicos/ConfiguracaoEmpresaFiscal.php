<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Enums\AmbienteFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;
use App\Modulos\EducaFiscal\Infra\ClienteFocus;
use App\Modulos\EducaFiscal\Repositorios\EmpresaFiscalRepositorio;
use App\Modulos\EducaFiscal\Seguranca\CertificadoA1;
use App\Modulos\EducaFiscal\Seguranca\CofreFiscal;
use App\Modulos\EducaFiscal\Seguranca\SanitizadorFiscal;

/**
 * Cadastro da escola na Focus a partir da tela do Educa: dados, certificado A1 e CSC.
 *
 * - O certificado e a senha vão só para a Focus. No Educa ficam impressão digital e validade.
 * - Os tokens que a Focus devolve (homologação e produção) vão para o cofre, por integração.
 * - Antes do envio real há sempre a simulação (dry_run=1), que valida sem efeito.
 */
final class ConfiguracaoEmpresaFiscal
{
    private const TEXTO = [
        'nome', 'nome_fantasia', 'logradouro', 'numero', 'complemento', 'bairro', 'municipio',
        'uf', 'telefone', 'email', 'csc_nfce_homologacao', 'csc_nfce_producao',
    ];

    private const DIGITOS = [
        'cnpj', 'cep', 'inscricao_municipal', 'inscricao_estadual', 'regime_tributario',
        'id_token_nfce_homologacao', 'id_token_nfce_producao',
    ];

    public function __construct(
        private readonly ClienteFocus $cliente,
        private readonly EmpresaFiscalRepositorio $repositorio,
        private readonly CofreFiscal $cofre
    ) {
    }

    /**
     * @param array<string,mixed> $form POST da tela
     * @return array{empresa_id:int,focus_id:int,criada:bool,avisos:list<string>,tokens:list<string>,certificado_valido_ate:?string}
     */
    public function salvar(
        string $tenantRef,
        string $tokenRevenda,
        array $form,
        ?string $pfx,
        ?string $senha,
        \DateTimeImmutable $agora
    ): array {
        if (trim($tokenRevenda) === '') {
            throw new FiscalException('token_revenda_ausente', 'O token de revenda da Focus ainda não foi gravado no Master (Configuração › Focus NFe).');
        }
        $usos = self::usos($form);
        if ($usos === []) {
            throw new FiscalException('uso_obrigatorio', 'Marque se esta empresa emite mensalidade, material didático ou os dois.');
        }
        $entrada = self::entrada($form);
        $cnpj = (string) ($entrada['cnpj'] ?? '');
        if (!preg_match('/^\d{14}$/', $cnpj)) {
            throw new FiscalException('cnpj_invalido', 'Informe o CNPJ com 14 dígitos.');
        }
        $existente = $this->repositorio->empresaPorCnpj($cnpj);
        $focusId = $existente === null ? null : $this->focusId((int) $existente['id']);

        $avisos = [];
        $certificado = null;
        if ($pfx !== null && $pfx !== '') {
            $certificado = CertificadoA1::ler($pfx, (string) $senha);
            $avisos = $certificado->conferir($cnpj, $agora);
            $entrada['arquivo_certificado_base64'] = base64_encode($pfx);
            $entrada['senha_certificado'] = (string) $senha;
        } elseif ($focusId === null) {
            throw new FiscalException('certificado_obrigatorio', 'No primeiro cadastro envie o certificado A1 e a senha.');
        }
        $corpo = CorpoEmpresaFocus::montar($entrada);

        [$focusId, $resultado] = $this->enviar($tokenRevenda, $cnpj, $focusId, $corpo);
        $criada = $existente === null;

        $validoAte = self::data($resultado['resposta']['certificado_valido_ate'] ?? null)
            ?? $certificado?->validoAte?->format('Y-m-d H:i:s');

        $empresaId = $this->repositorio->transacionar(function () use (
            $tenantRef, $existente, $corpo, $resultado, $certificado, $validoAte, $avisos, $usos, $form
        ): int {
            $dados = self::dadosLocais($corpo);
            $unidadeId = (int) ($form['unidade_id'] ?? 0);
            if ($unidadeId > 0) {
                $dados['unidade_id'] = $unidadeId;
            }
            if ($existente === null) {
                $empresa = $this->repositorio->salvarEmpresa($dados + ['cnpj' => $corpo['cnpj'], 'unidade_id' => $dados['unidade_id'] ?? null]);
            } else {
                $this->repositorio->atualizarDadosEmpresa((int) $existente['id'], $dados);
                $empresa = $existente;
            }
            $empresaId = (int) $empresa['id'];
            foreach ([AmbienteFiscal::Homologacao, AmbienteFiscal::Producao] as $ambiente) {
                $integracao = $this->repositorio->garantirIntegracao($empresaId, $ambiente->value);
                $this->repositorio->vincularProvedor((int) $integracao['id'], (string) $resultado['id']);
                $token = $resultado['token_' . $ambiente->value] ?? null;
                if ($token !== null) {
                    $aad = CofreFiscal::aad($tenantRef, (int) $integracao['id'], $ambiente->value, 'token');
                    $this->repositorio->salvarCredencial((int) $integracao['id'], 'token', $this->cofre->cifrar($token, $aad));
                }
            }
            if ($certificado !== null) {
                $this->repositorio->salvarCertificado($empresaId, $certificado->fingerprint, $validoAte, 'enviado_focus');
            }
            $capacidades = [];
            foreach (['habilita_nfe', 'habilita_nfce', 'habilita_nfse', 'habilita_nfsen_producao', 'habilita_nfsen_homologacao'] as $flag) {
                if (array_key_exists($flag, $resultado['resposta'])) {
                    $capacidades[$flag] = (bool) $resultado['resposta'][$flag];
                } elseif (array_key_exists($flag, $corpo)) {
                    $capacidades[$flag] = (bool) $corpo[$flag];
                }
            }
            $this->repositorio->salvarConfiguracao($empresaId, AmbienteFiscal::Homologacao->value, 'cadastro_focus', [
                'focus_id' => (int) $resultado['id'],
                'capacidades' => $capacidades,
                'certificado_valido_ate' => $validoAte,
                'usos' => $usos,
                'avisos' => $avisos,
                'resposta' => SanitizadorFiscal::limpar($resultado['resposta']),
            ]);
            $cenario = CenarioNfse::doCadastro($capacidades, isset($corpo['regime_tributario']) ? (string) $corpo['regime_tributario'] : null);
            if ($cenario !== null) {
                foreach ([AmbienteFiscal::Homologacao, AmbienteFiscal::Producao] as $ambiente) {
                    $this->repositorio->salvarConfiguracao($empresaId, $ambiente->value, 'cenario_nfse', $cenario);
                }
            }
            return $empresaId;
        });

        $tokens = [];
        foreach (['homologacao', 'producao'] as $ambiente) {
            if (($resultado['token_' . $ambiente] ?? null) !== null) {
                $tokens[] = $ambiente;
            }
        }
        return [
            'empresa_id' => $empresaId,
            'focus_id' => $focusId,
            'criada' => $criada,
            'avisos' => $avisos,
            'tokens' => $tokens,
            'certificado_valido_ate' => $validoAte,
        ];
    }

    /**
     * Simula e depois envia. Se a Focus já conhece o CNPJ (cadastro feito por fora ou gravação
     * local que falhou), localiza a empresa e atualiza em vez de criar outra.
     *
     * @param array<string,mixed> $corpo
     * @return array{0:int,1:array{id:int,token_homologacao:?string,token_producao:?string,resposta:array<string,mixed>}}
     */
    private function enviar(string $token, string $cnpj, ?int $focusId, array $corpo): array
    {
        if ($focusId === null) {
            try {
                $this->cliente->criarEmpresa($token, $corpo, true);
                $resultado = $this->cliente->cadastrarEmpresa($token, $corpo);
                return [$resultado['id'], $resultado];
            } catch (FiscalException $e) {
                if ($e->codigo !== 'rejeitado_provedor') {
                    throw $e;
                }
                $focusId = $this->localizarNaFocus($token, $cnpj);
                if ($focusId === null) {
                    throw $e;
                }
            }
        }
        $this->cliente->atualizarEmpresa($token, $focusId, $corpo, true);
        $resultado = $this->cliente->atualizarCadastroEmpresa($token, $focusId, $corpo);
        return [$resultado['id'], $resultado];
    }

    private function localizarNaFocus(string $token, string $cnpj): ?int
    {
        $achadas = array_values(array_filter(
            $this->cliente->listarEmpresas($token, $cnpj),
            static fn (array $e): bool => preg_replace('/\D/', '', (string) ($e['cnpj'] ?? '')) === $cnpj
        ));
        return count($achadas) === 1 && (int) ($achadas[0]['id'] ?? 0) > 0 ? (int) $achadas[0]['id'] : null;
    }

    private function focusId(int $empresaId): ?int
    {
        foreach ($this->repositorio->resumoEmpresas() as $empresa) {
            if ((int) $empresa['id'] !== $empresaId) {
                continue;
            }
            foreach ($empresa['integracoes'] as $integracao) {
                $id = (int) ($integracao['provedor_empresa_id'] ?? 0);
                if ($id > 0) {
                    return $id;
                }
            }
        }
        return null;
    }

    /**
     * Cada empresa atende mensalidade, material didático ou os dois.
     * Valor desconhecido é ignorado.
     *
     * @param array<string,mixed> $form
     * @return list<string>
     */
    public static function usos(array $form): array
    {
        $marcados = $form['usos'] ?? [];
        if (is_string($marcados)) {
            $marcados = [$marcados];
        }
        if (!is_array($marcados)) {
            return [];
        }
        $saida = [];
        foreach ($marcados as $uso) {
            $uso = (string) $uso;
            if (in_array($uso, ['mensalidade', 'material_didatico'], true) && !in_array($uso, $saida, true)) {
                $saida[] = $uso;
            }
        }

        return $saida;
    }

    /**
     * @param array<string,mixed> $form
     * @return array<string,mixed>
     */
    public static function entrada(array $form): array
    {
        $entrada = [];
        foreach (self::TEXTO as $campo) {
            $valor = trim((string) ($form[$campo] ?? ''));
            if ($valor !== '') {
                $entrada[$campo] = mb_substr($valor, 0, 200);
            }
        }
        foreach (self::DIGITOS as $campo) {
            $valor = preg_replace('/\D/', '', (string) ($form[$campo] ?? '')) ?? '';
            if ($valor !== '') {
                $entrada[$campo] = $valor;
            }
        }
        $nfse = (string) ($form['nfse_tipo'] ?? 'nenhuma');
        $entrada['habilita_nfse'] = $nfse === 'municipal';
        $entrada['habilita_nfsen_producao'] = $nfse === 'nacional';
        $entrada['habilita_nfsen_homologacao'] = $nfse === 'nacional';
        $entrada['habilita_nfe'] = !empty($form['habilita_nfe']);
        $entrada['habilita_nfce'] = !empty($form['habilita_nfce']);
        if (isset($entrada['uf'])) {
            $entrada['uf'] = strtoupper(substr($entrada['uf'], 0, 2));
        }
        return $entrada;
    }

    /**
     * @param array<string,mixed> $corpo
     * @return array<string,mixed>
     */
    private static function dadosLocais(array $corpo): array
    {
        return [
            'razao_social' => (string) $corpo['nome'],
            'endereco_json' => [
                'logradouro' => $corpo['logradouro'] ?? null,
                'numero' => $corpo['numero'] ?? null,
                'complemento' => $corpo['complemento'] ?? null,
                'bairro' => $corpo['bairro'] ?? null,
                'municipio' => $corpo['municipio'] ?? null,
                'uf' => $corpo['uf'] ?? null,
                'cep' => isset($corpo['cep']) ? (string) $corpo['cep'] : null,
                'nome_fantasia' => $corpo['nome_fantasia'] ?? null,
                'email' => $corpo['email'] ?? null,
                'telefone' => $corpo['telefone'] ?? null,
            ],
            'inscricao_municipal' => isset($corpo['inscricao_municipal']) ? (string) $corpo['inscricao_municipal'] : null,
            'inscricao_estadual' => isset($corpo['inscricao_estadual']) ? (string) $corpo['inscricao_estadual'] : null,
            'crt' => isset($corpo['regime_tributario']) ? (string) $corpo['regime_tributario'] : null,
        ];
    }

    private static function data(mixed $valor): ?string
    {
        if (!is_string($valor) || !preg_match('/^\d{4}-\d{2}-\d{2}(?:[ T]\d{2}:\d{2}:\d{2})?/', $valor, $m)) {
            return null;
        }
        $data = str_replace('T', ' ', $m[0]);
        return strlen($data) === 10 ? $data . ' 00:00:00' : $data;
    }
}
