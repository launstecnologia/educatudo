<?php

namespace App\Modulos\EducaMail\Transporte;

use App\Modulos\EducaMail\Suporte\Sanitizador;

/**
 * Resultado normalizado de qualquer transporte.
 * aceito: provedor aceitou (não é entrega) · transitorio: pode repetir · permanente: não repete ·
 * incerto: não sabemos se saiu (não repete às cegas; reconcilia antes).
 */
final class ResultadoTransporte
{
    public const ACEITO = 'aceito';
    public const TRANSITORIO = 'transitorio';
    public const PERMANENTE = 'permanente';
    public const INCERTO = 'incerto';

    /** @param list<string> $suprimidos */
    private function __construct(
        public readonly string $tipo,
        public readonly ?string $idProvedor,
        public readonly string $mensagem,
        public readonly array $suprimidos = [],
        public readonly int $esperaSegundos = 0
    ) {
    }

    public static function aceito(?string $id, array $suprimidos = []): self
    {
        return new self(self::ACEITO, $id, '', array_values(array_map('strtolower', $suprimidos)));
    }

    public static function transitorio(string $mensagem, int $esperaSegundos = 0): self
    {
        return new self(self::TRANSITORIO, null, Sanitizador::erro($mensagem), [], $esperaSegundos);
    }

    public static function permanente(string $mensagem): self
    {
        return new self(self::PERMANENTE, null, Sanitizador::erro($mensagem));
    }

    public static function incerto(string $mensagem): self
    {
        return new self(self::INCERTO, null, Sanitizador::erro($mensagem));
    }
}
