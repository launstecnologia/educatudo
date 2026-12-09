<?php

namespace App\Modulos\EducaFiscal\Servicos;

/**
 * A central fiscal lista cada unidade ativa da instituição.
 * A confirmação da nota usa os dados da unidade escolhida.
 */
final class CadastroInstituicaoFiscal
{
    /**
     * @param list<array<string,mixed>> $unidades
     * @return array<string,mixed>|null
     */
    public static function escolher(array $unidades): ?array
    {
        $ativas = self::ativas($unidades);
        foreach ($ativas as $unidade) {
            if (strtolower(trim((string) ($unidade['tipo'] ?? ''))) === 'matriz') {
                return $unidade;
            }
        }

        return $ativas[0] ?? null;
    }

    /**
     * @param list<array<string,mixed>> $unidades
     * @return array<string,mixed>|null
     */
    public static function porId(array $unidades, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        foreach (self::ativas($unidades) as $unidade) {
            if ((int) ($unidade['id'] ?? 0) === $id) {
                return $unidade;
            }
        }

        return null;
    }

    /**
     * @param list<array<string,mixed>> $unidades
     * @param list<array<string,mixed>> $empresas
     * @return list<array{id:int,nome:string,tipo:string,cnpj:string,cidade:string,uf:string,empresa_id:int,pode_confirmar:bool}>
     */
    public static function listar(array $unidades, array $empresas): array
    {
        $porCnpj = [];
        foreach ($empresas as $empresa) {
            if (!is_array($empresa)) {
                continue;
            }
            $cnpj = self::digitos((string) ($empresa['cnpj'] ?? ''));
            $id = (int) ($empresa['id'] ?? 0);
            if ($cnpj !== '' && $id > 0) {
                $porCnpj[$cnpj] = $id;
            }
        }
        $linhas = [];
        foreach (self::ativas($unidades) as $unidade) {
            $cnpj = trim((string) ($unidade['cnpj'] ?? ''));
            $digitos = self::digitos($cnpj);
            $linhas[] = [
                'id' => (int) ($unidade['id'] ?? 0),
                'nome' => trim((string) ($unidade['nome'] ?? '')),
                'tipo' => strtolower(trim((string) ($unidade['tipo'] ?? ''))),
                'cnpj' => $cnpj,
                'cidade' => trim((string) ($unidade['cidade'] ?? '')),
                'uf' => strtoupper(trim((string) ($unidade['uf'] ?? ''))),
                'empresa_id' => $porCnpj[$digitos] ?? 0,
                'pode_confirmar' => strlen($digitos) === 14,
            ];
        }

        return $linhas;
    }

    /**
     * @param list<array<string,mixed>> $unidades
     * @return list<array<string,mixed>>
     */
    private static function ativas(array $unidades): array
    {
        $ativas = [];
        foreach ($unidades as $unidade) {
            if (!is_array($unidade)) {
                continue;
            }
            if (array_key_exists('ativo', $unidade) && (string) $unidade['ativo'] === '0') {
                continue;
            }
            $ativas[] = $unidade;
        }

        return $ativas;
    }

    private static function digitos(string $valor): string
    {
        return preg_replace('/\D/', '', $valor) ?? '';
    }

    /**
     * @param array<string,mixed> $unidade
     * @return array<string,string>
     */
    public static function paraFormulario(array $unidade): array
    {
        $nome = trim((string) ($unidade['nome'] ?? ''));
        $razao = trim((string) ($unidade['razao_social'] ?? ''));

        return [
            'cnpj' => trim((string) ($unidade['cnpj'] ?? '')),
            'nome' => $razao !== '' ? $razao : $nome,
            'nome_fantasia' => $nome,
            'logradouro' => trim((string) ($unidade['endereco'] ?? '')),
            'numero' => trim((string) ($unidade['numero'] ?? '')),
            'complemento' => trim((string) ($unidade['complemento'] ?? '')),
            'bairro' => trim((string) ($unidade['bairro'] ?? '')),
            'municipio' => trim((string) ($unidade['cidade'] ?? '')),
            'uf' => strtoupper(trim((string) ($unidade['uf'] ?? ''))),
            'cep' => trim((string) ($unidade['cep'] ?? '')),
            'email' => trim((string) ($unidade['email'] ?? '')),
            'telefone' => trim((string) ($unidade['telefone'] ?? '')),
        ];
    }

    /**
     * O que já foi digitado permanece. Só entra dado da instituição em campo vazio.
     *
     * @param array<string,mixed> $rascunho
     * @param array<string,string> $instituicao
     * @return array<string,mixed>
     */
    public static function completar(array $rascunho, array $instituicao): array
    {
        foreach ($instituicao as $campo => $valor) {
            $atual = trim((string) ($rascunho[$campo] ?? ''));
            if ($atual === '' && $valor !== '') {
                $rascunho[$campo] = $valor;
            }
        }

        return $rascunho;
    }
}
