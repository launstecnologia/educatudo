<?php

namespace App\Modulos\EducaFiscal\Servicos;

use App\Modulos\EducaFiscal\Exceptions\FiscalException;

/**
 * Pedido misto vira documentos separados. Não emite nota e não classifica o produto.
 */
final class SeparadorDocumentoFiscal
{
    /**
     * @param list<array<string,mixed>> $itens
     * @return array{nfse:list<array<string,mixed>>,nfe:list<array<string,mixed>>,erros:list<array<string,mixed>>}
     */
    public static function separar(array $itens): array
    {
        $nfse = [];
        $nfe = [];
        $erros = [];
        foreach ($itens as $item) {
            $tipo = (string) ($item['tipo'] ?? '');
            if ($tipo === 'servico') {
                $nfse[] = $item;
                continue;
            }
            if (!in_array($tipo, ['fisico', 'digital'], true)) {
                $erros[] = ['produto_id' => (int) ($item['produto_id'] ?? 0), 'codigo' => 'tipo_desconhecido'];
                continue;
            }
            if (!is_array($item['perfil'] ?? null)) {
                $erros[] = ['produto_id' => (int) ($item['produto_id'] ?? 0), 'codigo' => 'perfil_ausente'];
                continue;
            }
            try {
                $perfil = PerfilTributarioFiscal::conferir($item['perfil']);
            } catch (FiscalException $e) {
                $erros[] = ['produto_id' => (int) ($item['produto_id'] ?? 0), 'codigo' => $e->codigo];
                continue;
            }
            if ($perfil['aprovado_por'] === null) {
                $erros[] = ['produto_id' => (int) ($item['produto_id'] ?? 0), 'codigo' => 'perfil_nao_aprovado'];
                continue;
            }
            $item['perfil'] = $perfil;
            $nfe[] = $item;
        }
        if ($nfse === [] && $nfe === [] && $erros === []) {
            throw new FiscalException('pedido_vazio', 'O pedido não tem itens para separar.');
        }
        return ['nfse' => $nfse, 'nfe' => $nfe, 'erros' => $erros];
    }
}
