<?php

namespace App\Http\Controllers\Reportes;

use App\Http\Controllers\Controller;
use App\Livewire\Reportes\CajasArqueos;
use App\Livewire\Reportes\ComprasReporte;
use App\Livewire\Reportes\ComprobantesReporte;
use App\Livewire\Reportes\InventarioKardex;
use App\Livewire\Reportes\ProductosVendidos;
use App\Livewire\Reportes\VentasCobros;
use Illuminate\Http\Request;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;

class ReportePdfController extends Controller
{
    private const REPORTES = [
        'ventas' => [VentasCobros::class, [
            'desde' => 'from', 'hasta' => 'to', 'caja' => 'cajaId',
            'modalidad' => 'modalidadFilter', 'tipo' => 'tipoFilter', 'buscar' => 'search',
        ]],
        'productos' => [ProductosVendidos::class, [
            'desde' => 'from', 'hasta' => 'to', 'categoria' => 'categoriaId', 'caja' => 'cajaId',
            'modalidad' => 'modalidadFilter', 'buscar' => 'search',
        ]],
        'cajas' => [CajasArqueos::class, [
            'desde' => 'from', 'hasta' => 'to', 'caja' => 'cajaId', 'estado' => 'stateFilter', 'buscar' => 'search',
        ]],
        'inventario' => [InventarioKardex::class, [
            'vista' => 'vista', 'desde' => 'from', 'hasta' => 'to', 'tipo_articulo' => 'tipoArticulo',
            'disponibilidad' => 'stockFilter', 'tipo_movimiento' => 'movimientoFilter', 'buscar' => 'search',
        ]],
        'compras' => [ComprasReporte::class, [
            'desde' => 'from', 'hasta' => 'to', 'proveedor' => 'proveedorId', 'estado' => 'stateFilter',
            'pago' => 'pagoFilter', 'buscar' => 'search',
        ]],
        'comprobantes' => [ComprobantesReporte::class, [
            'desde' => 'from', 'hasta' => 'to', 'tipo' => 'tipoFilter', 'estado' => 'stateFilter',
            'sunat' => 'sunatFilter', 'entorno' => 'entornoFilter', 'buscar' => 'search',
        ]],
    ];

    public function __invoke(Request $request, string $reporte): Response
    {
        abort_unless(isset(self::REPORTES[$reporte]), 404);

        [$clase, $filtros] = self::REPORTES[$reporte];
        /** @var Component $componente */
        $componente = app($clase);

        foreach ($filtros as $parametro => $propiedad) {
            $valor = $request->query($parametro);

            if (is_string($valor) || is_numeric($valor)) {
                $componente->{$propiedad} = (string) $valor;
            }
        }

        $respuesta = app()->call([$componente, 'exportarPdf']);

        abort_unless($respuesta instanceof Response, 422, 'No se pudo generar el PDF con esos filtros.');

        return $respuesta;
    }
}
