<?php

namespace App\Services\Facturacion;

use App\Models\Comprobante;

final class IdentidadComprobante
{
    public static function dato(Comprobante $c, string $campo): string
    {
        $valor = $c->configuracion_tributaria[$campo] ?? '';

        return is_string($valor) ? $valor : '';
    }

    public static function nombre(Comprobante $c): string
    {
        return (string) $c->emisor['ruc'].'-'.self::dato($c, 'tipo').'-'.self::dato($c, 'serie').'-'.self::correlativoFiscal($c);
    }

    public static function numero(Comprobante $c): string
    {
        return self::dato($c, 'serie').'-'.str_pad((string) $c->correlativo, 8, '0', STR_PAD_LEFT);
    }

    public static function correlativoFiscal(Comprobante $c): string
    {
        // Missing snapshot means a legacy identity. Never change its signed number or filename.
        return self::dato($c, 'correlativo_xml') ?: (string) $c->correlativo;
    }

    public static function numeroFiscal(Comprobante $c): string
    {
        return self::dato($c, 'serie').'-'.self::correlativoFiscal($c);
    }
}
