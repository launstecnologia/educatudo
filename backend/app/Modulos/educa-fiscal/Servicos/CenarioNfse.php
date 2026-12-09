<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Enums\TipoDocumentoFiscal;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Cenários oficiais da NFS-e na reforma.
 * Fonte: https://doc.focusnfe.com.br/reference/nfse-os-tres-cenarios-de-emissao.md (28/10/2026).
 * Não escolhe alíquota. MEI é sempre C. Simples Nacional passa a ser C em 01/11/2026.
 */
final class CenarioNfse
{
    public static function conferir(string $cenario, bool $habilitaNfse, bool $habilitaNacional, ?string $regime, \DateTimeImmutable $hoje): string
    {
        if (!in_array($cenario, ['A', 'B', 'C'], true)) {
            throw new FiscalException('cenario_invalido', 'O cenário da NFS-e é A, B ou C.');
        }
        if ($habilitaNfse && $habilitaNacional) {
            throw new FiscalException('flags_nfse', 'NFSe municipal e NFSe Nacional de produção não podem ficar ligadas juntas.');
        }
        if ($regime === 'mei' && $cenario !== 'C') {
            throw new FiscalException('cenario_obrigatorio', 'MEI emite no ambiente nacional, cenário C.');
        }
        if ($regime === 'simples_nacional' && $hoje >= new \DateTimeImmutable('2026-11-01') && $cenario !== 'C') {
            throw new FiscalException('cenario_obrigatorio', 'Simples Nacional emite no ambiente nacional a partir de 01/11/2026.');
        }
        $municipal = $cenario !== 'C';
        if ($habilitaNfse !== $municipal || $habilitaNacional !== ($cenario === 'C')) {
            throw new FiscalException('cenario_incoerente', 'As flags da empresa não batem com o cenário da NFS-e.');
        }
        return $cenario;
    }

    public static function tipo(string $cenario): TipoDocumentoFiscal
    {
        return $cenario === 'A' ? TipoDocumentoFiscal::Nfse : TipoDocumentoFiscal::Nfsen;
    }
}
