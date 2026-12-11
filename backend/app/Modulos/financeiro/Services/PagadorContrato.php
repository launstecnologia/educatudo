<?php

namespace App\Modulos\Financeiro\Services;

use App\Modulos\Cnab\Bb\Util\CnabDigito;

/**
 * Dados do responsável financeiro gravados no contrato (quem paga o boleto).
 * Uma regra só para criar e para corrigir o contrato: nome obrigatório; CPF/CNPJ opcional,
 * mas, se informado, com os dígitos certos (o banco recusa o boleto com documento inválido).
 */
final class PagadorContrato
{
    /**
     * @param array<string,mixed> $entrada responsavel_nome, responsavel_cpf, responsavel_email, responsavel_telefone
     * @return array{responsavel_nome:string,responsavel_cpf:?string,responsavel_email:?string,responsavel_telefone:?string}
     */
    public static function normalizar(array $entrada): array
    {
        $nome = trim((string) ($entrada['responsavel_nome'] ?? ''));
        // Sem pontuação: CNPJ formatado (18) não cabe na coluna (14). Mantém letras do CNPJ alfanumérico.
        $doc = CnabDigito::normalizarDocumento((string) ($entrada['responsavel_cpf'] ?? ''));
        $email = trim((string) ($entrada['responsavel_email'] ?? ''));
        $telefone = trim((string) ($entrada['responsavel_telefone'] ?? ''));

        if ($nome === '') {
            throw new \InvalidArgumentException('Informe o nome do responsável financeiro.');
        }
        if ($doc !== '' && !CnabDigito::documentoValido($doc)) {
            throw new \InvalidArgumentException('CPF/CNPJ do responsável financeiro inválido (' . $doc . '): confira os dígitos.');
        }
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('E-mail do responsável financeiro inválido.');
        }
        return [
            'responsavel_nome' => $nome,
            'responsavel_cpf' => $doc !== '' ? $doc : null,
            'responsavel_email' => $email !== '' ? $email : null,
            'responsavel_telefone' => $telefone !== '' ? $telefone : null,
        ];
    }
}
