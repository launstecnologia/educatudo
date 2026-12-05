<?php

namespace App\Modulos\Cnab\Bb\Adaptadores;

use App\Modulos\Cnab\Bb\Contracts\AdaptadorCnabInterface;
use App\Modulos\Cnab\Bb\Layout\GeradorCnab240Bb;
use App\Modulos\Cnab\Bb\Layout\ParserCnab240Bb;

final class AdaptadorCnab240Bb implements AdaptadorCnabInterface
{
    public const CODIGO_BANCO = '001';
    public const LAYOUT = 'cnab240';

    private GeradorCnab240Bb $gerador;
    private ParserCnab240Bb $parser;

    public function __construct(?GeradorCnab240Bb $gerador = null, ?ParserCnab240Bb $parser = null)
    {
        $this->gerador = $gerador ?? new GeradorCnab240Bb();
        $this->parser = $parser ?? new ParserCnab240Bb();
    }

    public function validarConfiguracao(array $carteira): array
    {
        $erros = [];
        foreach (['documento_beneficiario', 'agencia', 'numero_conta', 'convenio', 'carteira_cobranca'] as $campo) {
            if (trim((string) ($carteira[$campo] ?? '')) === '') {
                $erros[] = "Campo obrigatório ausente: {$campo}";
            }
        }
        if ((string) ($carteira['codigo_banco'] ?? self::CODIGO_BANCO) !== self::CODIGO_BANCO) {
            $erros[] = 'Somente Banco do Brasil (001) neste adaptador.';
        }
        return $erros;
    }

    public function gerarRemessa(array $carteira, array $titulos, int $sequenciaArquivo): array
    {
        return $this->gerador->gerar($carteira, $titulos, $sequenciaArquivo);
    }

    public function interpretarRetorno(string $conteudoArquivo): array
    {
        return $this->parser->interpretar($conteudoArquivo);
    }

    public function gerarBoleto(array $titulo, array $carteira): array
    {
        try {
            $b = $this->gerador->montarBoleto($carteira, $titulo);
            return [
                'linha_digitavel' => $b['linha_digitavel'],
                'codigo_barras' => $b['codigo_barras'],
                'nosso_numero' => (string) ($titulo['nosso_numero'] ?? ''),
                'pendencias' => [],
            ];
        } catch (\Throwable $e) {
            return [
                'linha_digitavel' => null,
                'codigo_barras' => null,
                'nosso_numero' => null,
                'pendencias' => [$e->getMessage()],
            ];
        }
    }

    public function capacidades(): array
    {
        return [
            'remessa' => true,
            'retorno' => true,
            'boleto_pdf' => true,
            'protesto' => false,
            'pix_hibrido' => false,
            'cnab400' => false,
        ];
    }
}
