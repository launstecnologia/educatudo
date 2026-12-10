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

    /**
     * Cenário gravado a partir do cadastro na Focus: quem tem o ambiente nacional ligado é C;
     * quem tem só a NFS-e municipal é A. Sem NFS-e, não há cenário.
     *
     * @param array<string,mixed> $capacidades flags habilita_* devolvidas pela Focus
     * @return array{cenario:string,regime:?string,habilita_nfse:bool,habilita_nfsen_producao:bool}|null
     */
    public static function doCadastro(array $capacidades, ?string $regimeTributario): ?array
    {
        $nacional = !empty($capacidades['habilita_nfsen_producao']) || !empty($capacidades['habilita_nfsen_homologacao']);
        $municipal = !empty($capacidades['habilita_nfse']);
        if (!$nacional && !$municipal) {
            return null;
        }
        $cenario = $nacional ? 'C' : 'A';
        return [
            'cenario' => $cenario,
            'regime' => self::regime($regimeTributario),
            'habilita_nfse' => $cenario !== 'C',
            'habilita_nfsen_producao' => $cenario === 'C',
        ];
    }

    /** Regime da Focus (1 e 2 Simples Nacional, 3 normal, 4 MEI) no vocabulário do cenário. */
    public static function regime(?string $regimeTributario): ?string
    {
        return match ((string) $regimeTributario) {
            '1', '2' => 'simples_nacional',
            '4' => 'mei',
            default => null,
        };
    }

    public static function tipo(string $cenario): TipoDocumentoFiscal
    {
        return $cenario === 'A' ? TipoDocumentoFiscal::Nfse : TipoDocumentoFiscal::Nfsen;
    }
}
