<?php

namespace App\Services\Facturacion;

use App\Models\Comprobante;
use App\Models\ComprobanteDetalle;
use App\Models\ConfiguracionFacturacion;
use App\Models\ResumenDiario;
use App\Models\ResumenDiarioDetalle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

final class DatosApiFacturacion
{
    /** @return array<string, mixed> */
    public function venta(Comprobante $comprobante, ConfiguracionFacturacion $config): array
    {
        $fecha = CarbonImmutable::parse(IdentidadComprobante::dato($comprobante, 'fecha_hora'))->setTimezone('America/Lima');
        ReglasFiscales::exigir(bccomp($comprobante->operaciones_gratuitas, '0', 2) === 0 && bccomp($comprobante->descuento, '0', 2) === 0, 'Confirma primero con el proveedor el formato para descuentos y cortesías en la API.');

        return [
            'ose' => 0,
            'emisor' => $this->emisor($comprobante->emisor, $config) + ['ose' => 0],
            'cliente' => [
                'tipo_documento' => $comprobante->receptor['tipo'],
                'ruc' => $comprobante->receptor['numero'],
                'razon_social' => $comprobante->receptor['nombre'],
                'direccion' => $comprobante->receptor['direccion'],
                'pais' => 'PE',
            ],
            'cabecera' => [
                'tipo_operacion' => '0101',
                'tipo_comprobante' => IdentidadComprobante::dato($comprobante, 'tipo'),
                'serie' => IdentidadComprobante::dato($comprobante, 'serie'),
                'correlativo' => $comprobante->correlativo,
                'fecha_emision' => $fecha->toDateString(),
                'hora_emision' => $fecha->format('H:i:s'),
                'fecha_vencimiento' => $fecha->toDateString(),
                'forma_pago' => 'Contado',
                'monto_credito' => 0,
                'moneda' => $comprobante->moneda,
                'total_op_gravadas' => IdentidadComprobante::dato($comprobante, 'gravadas'),
                'total_op_exoneradas' => IdentidadComprobante::dato($comprobante, 'exoneradas'),
                'total_op_inafectas' => IdentidadComprobante::dato($comprobante, 'inafectas'),
                'igv' => $comprobante->impuestos,
                'icbper' => 0,
                'total_antes_impuestos' => $comprobante->valor_venta,
                'total_impuestos' => $comprobante->impuestos,
                'total_despues_impuestos' => $comprobante->total,
                'total_a_pagar' => $comprobante->total,
                'descuento_global' => 0,
                'suma_descuento_item' => 0,
                'anexo_sucursal' => '0000',
                'cuotas' => [],
            ],
            'items' => $comprobante->detalles()->orderBy('id')->get()->values()
                ->map(fn (ComprobanteDetalle $detalle, int $indice): array => $this->linea($detalle, $indice + 1))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function resumen(ResumenDiario $resumen, ConfiguracionFacturacion $config): array
    {
        return [
            'ose' => 0,
            'emisor' => $this->emisor($resumen->emisor, $config),
            'cabecera' => [
                'tipo_comprobante' => 'RC',
                'tipodoc' => 'RC',
                'serie' => $resumen->fecha_generacion->format('Ymd'),
                'correlativo' => $resumen->correlativo,
                'fecha_emision' => $resumen->fecha_emision->toDateString(),
                'fecha_envio' => $resumen->fecha_generacion->toDateString(),
            ],
            'items' => $resumen->detalles()->with('comprobante')->orderBy('linea')->get()
                ->map(function (ResumenDiarioDetalle $detalle): array {
                    $comprobante = $detalle->comprobante;

                    return [
                        'tipodoc_ad' => $comprobante->receptor['tipo'],
                        'numdoc_ad' => $comprobante->receptor['numero'],
                        'item' => $detalle->linea,
                        'tipodoc' => IdentidadComprobante::dato($comprobante, 'tipo'),
                        'serie' => IdentidadComprobante::dato($comprobante, 'serie'),
                        'correlativo' => (string) $comprobante->correlativo,
                        'condicion' => 1,
                        'moneda' => $comprobante->moneda,
                        'importe_total' => $comprobante->total,
                        'op_gravadas' => IdentidadComprobante::dato($comprobante, 'gravadas'),
                        'op_exoneradas' => IdentidadComprobante::dato($comprobante, 'exoneradas'),
                        'op_inafectas' => IdentidadComprobante::dato($comprobante, 'inafectas'),
                        'total_impuestos' => $comprobante->impuestos,
                        'igv_total' => $comprobante->impuestos,
                        'codigos' => [1000, 'IGV', 'VAT'],
                    ];
                })->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function consulta(ResumenDiario $resumen, ConfiguracionFacturacion $config): array
    {
        ReglasFiscales::exigir(filled($resumen->ticket), 'El resumen aún no tiene un ticket de SUNAT.');

        return [
            'emisor' => $this->emisor($resumen->emisor, $config),
            'cabecera' => ['tipo_comprobante' => 'CS', 'ticket' => $resumen->ticket, 'nombre_xml' => $resumen->nombre],
        ];
    }

    /** @param array<string, mixed> $emisor
     * @return array<string, mixed>
     */
    private function emisor(array $emisor, ConfiguracionFacturacion $config): array
    {
        return Arr::only($emisor, ['ruc', 'razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito']) + [
            'tipodoc' => '6',
            'pais' => 'PE',
            'usuario_sol' => $config->usuario_sol,
            'clave_sol' => $config->clave_sol,
        ];
    }

    /** @return array<string, mixed> */
    private function linea(ComprobanteDetalle $detalle, int $numero): array
    {
        $codigos = match ($detalle->tipo_afectacion_igv) {
            '10' => ['S', '10', 1000, 'IGV', 'VAT'],
            '20' => ['E', '20', 9997, 'EXO', 'VAT'],
            '30' => ['O', '30', 9998, 'INA', 'FRE'],
            default => throw ValidationException::withMessages(['afectacion' => 'La afectación de este producto requiere confirmar el formato con el proveedor.']),
        };

        return [
            'item' => $numero,
            'codigo' => $detalle->codigo_producto === '' ? 0 : $detalle->codigo_producto,
            'nombre' => $detalle->descripcion,
            'cantidad' => $detalle->cantidad,
            'unidad' => $detalle->unidad_sunat,
            'valor_unitario' => $detalle->valor_unitario,
            'precio_lista' => $detalle->precio_unitario,
            'valor_total' => $detalle->base_imponible,
            'igv' => $detalle->impuestos,
            'icbper' => 0,
            'factor_icbper' => 0,
            'porcentaje_igv' => $detalle->tasa_impuesto,
            'total_antes_impuestos' => $detalle->base_imponible,
            'total_impuestos' => $detalle->impuestos,
            'codigos' => $codigos,
        ];
    }
}
