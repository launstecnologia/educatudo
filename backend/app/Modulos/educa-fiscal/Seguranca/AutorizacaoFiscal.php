<?php

namespace App\Modulos\EducaFiscal\Seguranca;

use App\Core\AdminPermissionMatrix;
use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Permissões separadas. Emitir não autoriza cancelar, configurar, exportar nem ver dado pessoal.
 */
final class AutorizacaoFiscal
{
    /** @var array<string,array{0:string,1:string}> */
    private const ACOES = [
        'configurar' => ['educa_fiscal_configurar', 'alterar'],
        'emitir' => ['educa_fiscal_emitir', 'cadastrar'],
        'cancelar' => ['educa_fiscal_cancelar', 'excluir'],
        'consultar' => ['educa_fiscal_consultar', 'visualizar'],
        'exportar' => ['educa_fiscal_exportar', 'visualizar'],
        'dados_pessoais' => ['educa_fiscal_dados_pessoais', 'visualizar'],
    ];

    public static function permite(array $permissoes, string $acao): bool
    {
        [$modulo, $acaoMatriz] = self::par($acao);
        return AdminPermissionMatrix::can($permissoes, $modulo, $acaoMatriz);
    }

    /** @return array{0:string,1:string} */
    private static function par(string $acao): array
    {
        if (!isset(self::ACOES[$acao])) {
            throw new FiscalException('acao_invalida', 'Ação fiscal desconhecida.');
        }
        return self::ACOES[$acao];
    }
}
