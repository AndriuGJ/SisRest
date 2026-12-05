<?php

namespace App\Support;

final class Folio
{
    public const string Compra = 'COMP';

    public const string Pedido = 'PED';

    public const string Cobro = 'COB';

    public const string Devolucion = 'DEV';

    public const string Preparacion = 'PREP';

    public static function mostrar(string $prefijo, int $id): string
    {
        return sprintf('%s-%08d', $prefijo, $id);
    }

    public static function id(string $prefijo, string $busqueda): ?int
    {
        if (! preg_match('/^'.$prefijo.'-0*([1-9][0-9]*)$/iD', $busqueda, $partes)) {
            return null;
        }

        $id = filter_var($partes[1], FILTER_VALIDATE_INT);

        return $id === false ? null : $id;
    }
}
