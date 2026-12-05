<?php

namespace App\Services\Facturacion;

use App\Models\Comprobante;
use App\Support\Cantidad;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Carbon\CarbonImmutable;

/** @phpstan-import-type Contenido from \App\Services\Impresion\FuenteImpresion */
class RepresentacionFiscal
{
    public const string ConsultaSunat = 'https://www.sunat.gob.pe/accesosDirectos/validaComprobante-p.html';

    public function qr(Comprobante $c): string
    {
        return implode('|', [(string) $c->emisor['ruc'], IdentidadComprobante::dato($c, 'tipo'), IdentidadComprobante::dato($c, 'serie'), IdentidadComprobante::correlativoFiscal($c), $c->impuestos, $c->total, $c->fecha_emision->toDateString(), (string) $c->receptor['tipo'], (string) $c->receptor['numero']]);
    }

    public function qrImagen(Comprobante $c): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode((new Writer(new ImageRenderer(new RendererStyle(180), new SvgImageBackEnd)))->writeString($this->qr($c)));
    }

    /** @return Contenido */
    public function contenido(Comprobante $c): array
    {
        $esFactura = IdentidadComprobante::dato($c, 'tipo') === '01';
        $titulo = $esFactura ? 'Factura electrónica' : 'Boleta de venta electrónica';
        $razonSocial = (string) $c->emisor['razon_social'];
        $nombreComercial = trim((string) ($c->emisor['nombre_comercial'] ?? ''));
        $ubicacion = implode(' - ', array_filter([
            $c->emisor['distrito'] ?? '', $c->emisor['provincia'] ?? '', $c->emisor['departamento'] ?? '',
        ]));
        $empresa = array_values(array_filter([
            $razonSocial, $nombreComercial !== $razonSocial ? $nombreComercial : '',
            (string) $c->emisor['direccion'], $ubicacion, 'RUC: '.$c->emisor['ruc'],
        ]));

        $fechaHora = IdentidadComprobante::dato($c, 'fecha_hora');
        $fecha = $c->fecha_emision->format('d/m/Y');
        if ($fechaHora !== '') {
            $fecha .= ' · HORA: '.CarbonImmutable::parse($fechaHora)->timezone('America/Lima')->format('H:i:s');
        }

        $datos = [
            'MONEDA: '.($c->moneda === 'PEN' ? 'SOLES' : $c->moneda),
            'FORMA DE PAGO: CONTADO',
            'CLIENTE: '.$c->receptor['nombre'],
        ];
        if (in_array((string) $c->receptor['tipo'], ['1', '6'], true)) {
            $datos[] = ($c->receptor['tipo'] === '6' ? 'RUC: ' : 'DNI: ').$c->receptor['numero'];
        }
        if (trim((string) $c->receptor['direccion']) !== '') {
            $datos[] = 'DIRECCIÓN: '.$c->receptor['direccion'];
        }

        $lineas = [];
        foreach ($c->detalles()->orderBy('id')->get() as $d) {
            $lineas[] = [
                'descripcion' => $d->descripcion, 'cantidad' => Cantidad::mostrar($d->cantidad),
                'nota' => '', 'extra' => [],
                'precio' => $d->precio_unitario, 'total' => $d->total,
            ];
        }

        $totales = [];
        $operaciones = ['gravadas' => 'Op. gravadas', 'exoneradas' => 'Op. exoneradas', 'inafectas' => 'Op. inafectas'];
        foreach ($operaciones as $clave => $nombre) {
            $monto = IdentidadComprobante::dato($c, $clave);
            if ($monto !== '' && bccomp($monto, '0', 2) > 0) {
                $totales[] = ['nombre' => $nombre, 'monto' => $monto];
            }
        }
        $totales[] = ['nombre' => 'Valor venta', 'monto' => $c->valor_venta];
        $tasa = IdentidadComprobante::dato($c, 'tasa');
        $totales[] = ['nombre' => 'IGV / IPM'.($tasa !== '' ? ' ('.Cantidad::mostrar($tasa).'%)' : ''), 'monto' => $c->impuestos];
        if (bccomp($c->operaciones_gratuitas, '0', 2) > 0) {
            $totales[] = ['nombre' => 'Op. gratuitas (referencial)', 'monto' => $c->operaciones_gratuitas];
        }
        $totales[] = ['nombre' => 'IMPORTE TOTAL', 'monto' => $c->total];

        $recibido = '0.00';
        $vuelto = '0.00';
        foreach ($c->cobro?->pagos()->with('medioPago')->get() ?? [] as $pago) {
            if ($pago->afecta_efectivo ?? $pago->medioPago?->afecta_efectivo) {
                $recibido = bcadd($recibido, $pago->monto_entregado, 2);
                $vuelto = bcadd($vuelto, $pago->vuelto, 2);
            }
        }
        $efectivo = bccomp($recibido, '0', 2) > 0 ? [
            ['nombre' => 'RECIBIDO (EFEC)', 'monto' => $recibido],
            ['nombre' => 'VUELTO', 'monto' => $vuelto],
        ] : [];

        $avisos = ['Representación impresa de la '.$titulo.'.', 'Consulte su documento en www.sunat.gob.pe', 'SUNAT: '.$c->estado_sunat->value];
        if ($c->hash_documento) {
            $avisos[] = 'Hash: '.$c->hash_documento;
        }
        if (IdentidadComprobante::numeroFiscal($c) !== IdentidadComprobante::numero($c)) {
            $avisos[] = 'Identidad fiscal original: '.IdentidadComprobante::numeroFiscal($c);
        }
        if (bccomp($c->operaciones_gratuitas, '0', 2) > 0) {
            $avisos[] = 'TRANSFERENCIA GRATUITA / SERVICIO PRESTADO GRATUITAMENTE';
        }
        if (IdentidadComprobante::dato($c, 'entorno') === 'beta') {
            array_unshift($avisos, 'BETA - PRUEBA SIN VALIDEZ TRIBUTARIA');
        }

        $tipo = $c->configuracion_tributaria['tipografia'] ?? null;
        $marca = ['logo' => is_string($c->emisor['logo_ruta'] ?? null) ? $c->emisor['logo_ruta'] : null];
        if (is_array($tipo) && is_string($tipo['fuente'] ?? null) && is_int($tipo['tickets'] ?? null) && is_bool($tipo['grafica'] ?? null)) {
            $marca['tipografia'] = ['fuente' => $tipo['fuente'], 'tamano' => $tipo['tickets'], 'grafica' => $tipo['grafica']];
        }

        return [
            ...$marca, 'formato' => 'venta_compacta', 'letras' => IdentidadComprobante::dato($c, 'leyenda'),
            'version' => 1, 'titulo' => mb_strtoupper($titulo), 'empresa' => $empresa,
            'referencia' => IdentidadComprobante::numero($c), 'fecha' => $fecha, 'datos' => $datos,
            'lineas' => $lineas, 'totales' => $totales, 'efectivo' => $efectivo, 'pagos' => [], 'avisos' => $avisos,
            'qr' => $this->qr($c), 'consulta' => self::ConsultaSunat,
        ];
    }
}
