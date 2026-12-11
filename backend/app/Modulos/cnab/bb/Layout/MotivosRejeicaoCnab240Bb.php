<?php

namespace App\Modulos\Cnab\Bb\Layout;

/**
 * Motivos de rejeição do retorno CNAB 240 do BB (Segmento T, posições 214–223, em pares de 2 dígitos).
 * Valem para os movimentos de rejeição: 03 (entrada), 26 (instrução) e 30 (alteração).
 * Nos movimentos de liquidação e baixa os mesmos pares têm outro significado: não use esta tabela neles.
 */
final class MotivosRejeicaoCnab240Bb
{
    /** Movimentos do retorno cujo motivo é de rejeição. */
    public const MOVIMENTOS = [
        '03' => 'Entrada rejeitada pelo BB',
        '26' => 'Instrução rejeitada pelo BB',
        '30' => 'Alteração de dados rejeitada pelo BB',
    ];

    private const TEXTOS = [
        '01' => 'código do banco inválido',
        '02' => 'código do registro detalhe inválido',
        '03' => 'código do segmento inválido',
        '04' => 'código de movimento não permitido para a carteira',
        '05' => 'código de movimento inválido',
        '06' => 'tipo ou número de inscrição do beneficiário inválido',
        '07' => 'agência, conta ou dígito inválido',
        '08' => 'nosso número inválido',
        '09' => 'nosso número duplicado',
        '10' => 'carteira inválida',
        '11' => 'forma de cadastramento do título inválida',
        '12' => 'tipo de documento inválido',
        '13' => 'identificação da emissão do boleto inválida',
        '14' => 'identificação da distribuição do boleto inválida',
        '15' => 'características da cobrança incompatíveis',
        '16' => 'data de vencimento inválida',
        '17' => 'data de vencimento anterior à data de emissão',
        '18' => 'vencimento fora do prazo de operação',
        '19' => 'título a cargo de banco correspondente com vencimento abaixo do prazo mínimo',
        '20' => 'valor do título inválido',
        '21' => 'espécie do título inválida',
        '22' => 'espécie não permitida para a carteira',
        '23' => 'aceite inválido',
        '24' => 'data de emissão inválida',
        '25' => 'data de emissão posterior à data de entrada',
        '26' => 'código de juros de mora inválido',
        '27' => 'valor ou taxa de juros de mora inválido',
        '28' => 'código do desconto inválido',
        '29' => 'valor do desconto maior ou igual ao valor do título',
        '30' => 'desconto a conceder não confere',
        '31' => 'já existe desconto concedido antes',
        '32' => 'valor do IOF inválido',
        '33' => 'valor do abatimento inválido',
        '34' => 'valor do abatimento maior ou igual ao valor do título',
        '35' => 'abatimento a conceder não confere',
        '36' => 'já existe abatimento concedido antes',
        '37' => 'código para protesto inválido',
        '38' => 'prazo para protesto inválido',
        '39' => 'pedido de protesto não permitido para o título',
        '40' => 'título com ordem de protesto emitida',
        '41' => 'pedido de cancelamento ou sustação para título sem instrução de protesto',
        '42' => 'código para baixa ou devolução inválido',
        '43' => 'prazo para baixa ou devolução inválido',
        '44' => 'código da moeda inválido',
        '45' => 'nome do pagador não informado',
        '46' => 'tipo ou número de inscrição (CPF/CNPJ) do pagador inválido',
        '47' => 'endereço do pagador não informado',
        '48' => 'CEP inválido',
        '49' => 'CEP sem praça de cobrança ou não localizado',
        '50' => 'CEP de um banco correspondente',
        '51' => 'CEP incompatível com a UF',
        '52' => 'UF inválida',
        '53' => 'tipo ou número de inscrição do sacador/avalista inválido',
        '54' => 'sacador/avalista não informado',
        '55' => 'nosso número no banco correspondente não informado',
        '56' => 'código do banco correspondente não informado',
        '57' => 'código da multa inválido',
        '58' => 'data da multa inválida',
        '59' => 'valor ou percentual da multa inválido',
        '60' => 'movimento para título não cadastrado',
        '61' => 'alteração da agência cobradora inválida',
        '62' => 'tipo de impressão inválido',
        '63' => 'entrada para título já cadastrado',
        '64' => 'número da linha inválido',
        '65' => 'código do banco para débito inválido',
        '66' => 'agência, conta ou dígito para débito inválido',
        '67' => 'dados para débito incompatíveis com a emissão do boleto',
        '88' => 'arquivo em duplicidade',
        '99' => 'contrato inexistente',
    ];

    public static function texto(string $codigo): ?string
    {
        return self::TEXTOS[$codigo] ?? null;
    }

    /** "46 - tipo ou número… ; 48 - CEP inválido". Código fora da tabela sai com o número e aviso do manual. */
    public static function descrever(string $bruto): string
    {
        $bruto = trim($bruto);
        if ($bruto === '' || preg_match('/^0+$/', $bruto)) {
            return 'não informado (consulte o arquivo de retorno)';
        }
        $partes = [];
        foreach (str_split($bruto, 2) as $par) {
            if ($par === '00' || trim($par) === '') {
                continue;
            }
            $texto = self::texto($par);
            $partes[] = $par . ' - ' . ($texto ?? 'código fora da tabela (ver manual CNAB 240 do BB)');
        }
        return $partes === [] ? 'não informado (consulte o arquivo de retorno)' : implode('; ', $partes);
    }
}
