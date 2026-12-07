<?php

namespace App\Modulos\Biblioteca\Services;

/**
 * Biblioteca ativa da requisição. O filtro some quando o módulo ainda não tem a migration.
 */
class BibliotecaContexto
{
    private static ?int $id = null;

    private static bool $filtrar = false;

    private static bool $mostrar = false;

    /** @var list<array<string, mixed>> */
    private static array $lista = [];

    /**
     * @param list<array<string, mixed>> $lista
     */
    public static function ligar(int $id, bool $mostrar, array $lista): void
    {
        self::$filtrar = true;
        self::$id = $id > 0 ? $id : 0;
        self::$mostrar = $mostrar && count($lista) > 1;
        self::$lista = $lista;
    }

    public static function limpar(): void
    {
        self::$id = null;
        self::$filtrar = false;
        self::$mostrar = false;
        self::$lista = [];
    }

    public static function id(): ?int
    {
        if (!self::$filtrar) {
            return null;
        }

        return self::$id;
    }

    public static function mostrarSeletor(): bool
    {
        return self::$mostrar;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function lista(): array
    {
        return self::$lista;
    }

    public static function aceita(?int $bibliotecaId): bool
    {
        $ativa = self::id();
        if ($ativa === null) {
            return true;
        }
        if ($ativa <= 0) {
            return false;
        }
        if ($bibliotecaId === null || $bibliotecaId <= 0) {
            return true;
        }

        return $bibliotecaId === $ativa;
    }
}
