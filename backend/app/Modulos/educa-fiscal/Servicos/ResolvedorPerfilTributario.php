<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Escolhe o perfil aprovado na vigência. Não completa classificação nem alíquota.
 */
final class ResolvedorPerfilTributario
{
    /**
     * @param list<array<string,mixed>> $perfis
     * @param array<string,mixed> $contexto
     * @return array<string,mixed>
     */
    public function resolver(array $perfis, int $produtoId, array $contexto, string $data): array
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $data)) {
            throw new FiscalException('vigencia_invalida', 'A data da operação usa AAAA-MM-DD.');
        }
        $aprovados = [];
        $houvePendente = false;
        foreach ($perfis as $perfil) {
            $conferido = PerfilTributarioFiscal::conferir($perfil);
            if ($conferido['produto_id'] !== $produtoId || $conferido['contexto'] !== PerfilTributarioFiscal::contextoDe($contexto)) {
                continue;
            }
            if ($conferido['vigente_de'] > $data || ($conferido['vigente_ate'] !== null && $conferido['vigente_ate'] < $data)) {
                continue;
            }
            if ($conferido['aprovado_por'] === null) {
                $houvePendente = true;
                continue;
            }
            $aprovados[] = $conferido;
        }
        if (count($aprovados) > 1) {
            throw new FiscalException('perfil_ambiguo', 'Há mais de um perfil aprovado para esta operação.');
        }
        if ($aprovados === []) {
            throw new FiscalException(
                $houvePendente ? 'perfil_nao_aprovado' : 'perfil_ausente',
                $houvePendente ? 'O perfil ainda não tem aprovação contábil.' : 'Não há perfil aprovado para este produto.'
            );
        }
        return $aprovados[0];
    }
}
