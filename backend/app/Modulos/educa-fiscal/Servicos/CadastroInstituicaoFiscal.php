<?php

namespace App\Modulos\EducaFiscal\Servicos;

/**
 * Copia o cadastro da instituição (unidade matriz) para o formulário da Focus.
 * Unidade inativa não entra. Sem matriz, vale a primeira unidade ativa.
 */
final class CadastroInstituicaoFiscal
{
    /**
     * @param list<array<string,mixed>> $unidades
     * @return array<string,mixed>|null
     */
    public static function escolher(array $unidades): ?array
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
        foreach ($ativas as $unidade) {
            if (strtolower(trim((string) ($unidade['tipo'] ?? ''))) === 'matriz') {
                return $unidade;
            }
        }

        return $ativas[0] ?? null;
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
