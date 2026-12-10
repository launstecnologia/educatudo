<?php

namespace App\Dominio\Escola\Services;

/**
 * Preenche a unidade com o que a Receita Federal publica do CNPJ.
 *
 * Vale para qualquer escola: nome fantasia vira o nome da unidade e, se não
 * houver fantasia, a razão social só entra no nome quando ele ainda está vazio.
 * Endereço, contato, matriz/filial e dependência administrativa vêm do cadastro.
 * INEP, diretor, secretário e atos não existem nessa consulta e não são inventados.
 * A dependência sai da natureza jurídica: municipal, estadual, federal ou,
 * nas entidades empresariais e sem fins lucrativos, privada.
 */
final class ConsultaCnpjUnidade
{
    /** @var callable(string): array<string, mixed> */
    private $fonte;

    /**
     * @param null|callable(string): array<string, mixed> $fonte
     */
    public function __construct(?callable $fonte = null)
    {
        $this->fonte = $fonte ?? fn (string $cnpj): array => $this->baixar($cnpj);
    }

    /**
     * @return array<string, string>
     */
    public function consultar(string $cnpj): array
    {
        $digitos = preg_replace('/\D+/', '', $cnpj) ?? '';
        if (!self::cnpjNumericoValido($digitos)) {
            throw new \InvalidArgumentException('Informe um CNPJ válido com 14 dígitos.');
        }

        $origem = ($this->fonte)($digitos);
        if (!is_array($origem) || trim((string) ($origem['razao_social'] ?? '')) === '') {
            throw new \RuntimeException('CNPJ não encontrado na Receita Federal.');
        }

        return self::mapear($origem, $digitos);
    }

    /**
     * @param array<string, mixed> $origem
     * @return array<string, string>
     */
    public static function mapear(array $origem, string $digitos): array
    {
        $razao = self::titulo((string) ($origem['razao_social'] ?? ''));
        $fantasia = self::titulo((string) ($origem['nome_fantasia'] ?? ''));
        $situacao = mb_strtoupper(trim((string) ($origem['descricao_situacao_cadastral'] ?? '')));

        return [
            'cnpj' => self::formatarCnpj($digitos),
            'razao_social' => $razao,
            'nome' => $fantasia !== '' ? $fantasia : $razao,
            'nome_fantasia' => $fantasia,
            'tipo' => self::tipo($origem),
            'dependencia_administrativa' => self::dependencia($origem),
            'endereco' => self::logradouro($origem),
            'numero' => self::numero((string) ($origem['numero'] ?? '')),
            'complemento' => self::titulo((string) ($origem['complemento'] ?? '')),
            'bairro' => self::titulo((string) ($origem['bairro'] ?? '')),
            'cidade' => self::titulo((string) ($origem['municipio'] ?? '')),
            'uf' => self::uf((string) ($origem['uf'] ?? '')),
            'cep' => self::formatarCep((string) ($origem['cep'] ?? '')),
            'telefone' => self::formatarTelefone((string) ($origem['ddd_telefone_1'] ?? '')),
            'email' => self::email($origem['email'] ?? ''),
            'aviso' => ($situacao !== '' && $situacao !== 'ATIVA')
                ? 'Situação cadastral na Receita: ' . self::titulo($situacao) . '.'
                : '',
        ];
    }

    /**
     * @param array<string, mixed> $origem
     */
    private static function tipo(array $origem): string
    {
        $descricao = mb_strtoupper(trim((string) ($origem['descricao_identificador_matriz_filial'] ?? '')));
        $codigo = (int) ($origem['identificador_matriz_filial'] ?? 0);
        if ($descricao === 'FILIAL' || $codigo === 2) {
            return 'filial';
        }
        if ($descricao === 'MATRIZ' || $codigo === 1) {
            return 'matriz';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $origem
     */
    private static function dependencia(array $origem): string
    {
        $texto = mb_strtolower(trim(
            (string) ($origem['natureza_juridica'] ?? '') . ' ' . (string) ($origem['ente_federativo_responsavel'] ?? '')
        ));
        if (str_contains($texto, 'municipal') || str_contains($texto, 'municipio') || str_contains($texto, 'município')) {
            return 'municipal';
        }
        if (str_contains($texto, 'estadual') || str_contains($texto, 'distrito federal')) {
            return 'estadual';
        }
        if (str_contains($texto, 'federal')) {
            return 'federal';
        }

        $codigo = (int) ($origem['codigo_natureza_juridica'] ?? 0);
        if ($codigo >= 2000 && $codigo < 5000) {
            return 'privada';
        }

        return '';
    }

    /**
     * @param array<string, mixed> $origem
     */
    private static function logradouro(array $origem): string
    {
        $tipo = trim((string) ($origem['descricao_tipo_de_logradouro'] ?? ''));
        $logradouro = trim((string) ($origem['logradouro'] ?? ''));
        if ($tipo !== '' && $logradouro !== '' && !str_contains(mb_strtoupper($logradouro), mb_strtoupper($tipo))) {
            $logradouro = $tipo . ' ' . $logradouro;
        }

        return self::titulo($logradouro);
    }

    private static function numero(string $numero): string
    {
        $numero = trim($numero);
        if ($numero === '' || $numero === '0') {
            return '';
        }
        if (mb_strtoupper($numero) === 'SN' || mb_strtoupper($numero) === 'S/N') {
            return 'S/N';
        }

        return $numero;
    }

    private static function titulo(string $texto): string
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
        if ($texto === '') {
            return '';
        }
        $particulas = ['de', 'da', 'do', 'das', 'dos', 'e'];
        $partes = explode(' ', mb_strtolower($texto, 'UTF-8'));
        foreach ($partes as $i => $parte) {
            if ($i > 0 && in_array($parte, $particulas, true)) {
                continue;
            }
            $partes[$i] = mb_convert_case($parte, MB_CASE_TITLE, 'UTF-8');
        }

        return implode(' ', $partes);
    }

    private static function uf(string $uf): string
    {
        $uf = strtoupper(trim($uf));

        return preg_match('/^[A-Z]{2}$/', $uf) ? $uf : '';
    }

    private static function email(mixed $email): string
    {
        $email = strtolower(trim((string) $email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : '';
    }

    private static function formatarCnpj(string $digitos): string
    {
        return substr($digitos, 0, 2) . '.'
            . substr($digitos, 2, 3) . '.'
            . substr($digitos, 5, 3) . '/'
            . substr($digitos, 8, 4) . '-'
            . substr($digitos, 12, 2);
    }

    private static function formatarCep(string $cep): string
    {
        $digitos = preg_replace('/\D+/', '', $cep) ?? '';
        if (strlen($digitos) !== 8) {
            return '';
        }

        return substr($digitos, 0, 5) . '-' . substr($digitos, 5, 3);
    }

    private static function formatarTelefone(string $telefone): string
    {
        $digitos = preg_replace('/\D+/', '', $telefone) ?? '';
        if (strlen($digitos) === 10) {
            return sprintf('(%s) %s-%s', substr($digitos, 0, 2), substr($digitos, 2, 4), substr($digitos, 6, 4));
        }
        if (strlen($digitos) === 11) {
            return sprintf('(%s) %s-%s', substr($digitos, 0, 2), substr($digitos, 2, 5), substr($digitos, 7, 4));
        }

        return '';
    }

    private static function cnpjNumericoValido(string $digitos): bool
    {
        if (!preg_match('/^\d{14}$/', $digitos) || preg_match('/^(\d)\1{13}$/', $digitos)) {
            return false;
        }
        for ($tamanho = 12; $tamanho <= 13; $tamanho++) {
            $soma = 0;
            $peso = $tamanho - 7;
            for ($i = 0; $i < $tamanho; $i++) {
                $soma += ((int) $digitos[$i]) * $peso;
                $peso = $peso === 2 ? 9 : $peso - 1;
            }
            $dv = $soma % 11 < 2 ? 0 : 11 - ($soma % 11);
            if ($dv !== (int) $digitos[$tamanho]) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function baixar(string $digitos): array
    {
        $urls = [
            'https://brasilapi.com.br/api/cnpj/v1/' . $digitos,
            'https://minhareceita.org/' . $digitos,
        ];
        $naoEncontrado = false;
        $falhaRede = false;
        foreach ($urls as $url) {
            $resposta = $this->httpGet($url);
            if ($resposta === null) {
                $falhaRede = true;
                continue;
            }
            if ($resposta['status'] === 404) {
                $naoEncontrado = true;
                continue;
            }
            if ($resposta['status'] === 200 && is_array($resposta['json']) && trim((string) ($resposta['json']['razao_social'] ?? '')) !== '') {
                return $resposta['json'];
            }
            $falhaRede = true;
        }
        if ($naoEncontrado && !$falhaRede) {
            throw new \RuntimeException('CNPJ não encontrado na Receita Federal.');
        }

        throw new \RuntimeException('Não foi possível consultar o CNPJ agora. Tente de novo.');
    }

    public static function urlPermitida(string $url): bool
    {
        return preg_match('#^https://(?:brasilapi\.com\.br/api/cnpj/v1/|minhareceita\.org/)[0-9]{14}$#', $url) === 1;
    }

    /**
     * @return array{status:int,json:?array<string,mixed>}|null
     */
    private function httpGet(string $url): ?array
    {
        if (!function_exists('curl_init') || !self::urlPermitida($url)) {
            return null;
        }

        $curl = curl_init($url);
        if ($curl === false) {
            return null;
        }
        $bruto = '';
        curl_setopt_array($curl, [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_PROXY => '',
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_USERAGENT => 'EducaTudo-Unidades/1.0',
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_WRITEFUNCTION => static function ($curl, string $parte) use (&$bruto): int {
                if (strlen($bruto) + strlen($parte) > 1000000) {
                    return 0;
                }
                $bruto .= $parte;

                return strlen($parte);
            },
        ]);
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        unset($curl);
        if ($ok !== true || $bruto === '') {
            return $status === 404 ? ['status' => 404, 'json' => null] : null;
        }
        $json = json_decode($bruto, true);

        return [
            'status' => $status,
            'json' => is_array($json) ? $json : null,
        ];
    }
}
