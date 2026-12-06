<?php

namespace App\Modulos\EducaConnect\Services;

final class EventosMetaService
{
    /** Separa cada atualização para que falhas e reentregas sejam independentes por escola. */
    public static function separar(array $lote): iterable
    {
        foreach ($lote['entry'] as $entrada) {
            foreach ($entrada['changes'] ?? [] as $mudanca) {
                if (($mudanca['field'] ?? '') !== 'messages') {
                    continue;
                }
                $valor = $mudanca['value'] ?? [];
                foreach (['messages', 'statuses'] as $tipo) {
                    foreach ($valor[$tipo] ?? [] as $item) {
                        $parte = ['metadata' => $valor['metadata'] ?? [], $tipo => [$item]];
                        yield ['entry' => [['id' => $entrada['id'], 'changes' => [['field' => 'messages', 'value' => $parte]]]]];
                    }
                }
            }
        }
    }
}
