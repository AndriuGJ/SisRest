<!doctype html><html lang="es"><head><meta charset="utf-8"><title>{{ $contenido['titulo'] }} {{ $contenido['referencia'] }}</title>@php
$visual = app(\App\Services\Configuracion\IdentidadVisual::class);
$tipo = $c->configuracion_tributaria['tipografia'] ?? ['fuente'=>'poppins','documentos'=>10];
$fuenteDocumento = is_array($tipo) && isset(\App\Services\Configuracion\IdentidadVisual::FUENTES[$tipo['fuente'] ?? '']) ? $tipo['fuente'] : 'poppins';
$tamanoDocumento = is_array($tipo) ? max(8,min(14,(int)($tipo['documentos'] ?? 10))) : 10;
$logoDocumento = $visual->logoDatos($contenido['logo'] ?? null);
@endphp
<style>@font-face{font-family:EmpresaDocumento;src:url("{{ $visual->fuenteArchivo($fuenteDocumento) }}") format('truetype');font-weight:400}@font-face{font-family:EmpresaDocumento;src:url("{{ $visual->fuenteArchivo($fuenteDocumento,600) }}") format('truetype');font-weight:700}body{font-family:EmpresaDocumento,DejaVu Sans,sans-serif;font-size:{{ $tamanoDocumento }}pt;color:#222;margin:18px}h1{font-size:18px}h2{font-size:14px}p{margin:4px 0}table{border-collapse:collapse;width:100%;margin-top:16px}th,td{border-bottom:1px solid #ddd;padding:9px 5px;text-align:left}th{background:#f5f5f5}.right{text-align:right}.beta{padding:12px;border:1px solid #a66b00;background:#fff4db;font-weight:bold}.meta{margin:20px 0}.hash{font-size:8px;overflow-wrap:anywhere}.total{font-size:14px;font-weight:bold}.cabecera{text-align:center;border-bottom:1px solid #ddd;padding-bottom:12px}.logo{display:block;margin:0 auto 12px;max-width:150px;max-height:80px}</style>
@if($compacto)
<style>
@page { margin: 4mm; }
body { margin: 0; font-size: 9pt; }
h1 { font-size: 12pt; margin: 6px 0; }
h2 { font-size: 11pt; margin: 4px 0; }
table { margin-top: 6px; table-layout: fixed; }
th, td { padding: 4px 2px; vertical-align: top; overflow-wrap: break-word; }
.meta { margin: 8px 0; }
.beta { padding: 5px; }
.cabecera { padding-bottom: 5px; overflow-wrap: break-word; }
.logo { max-width: 110px; max-height: 58px; margin-bottom: 6px; }
.hash { overflow-wrap: break-word; }
.qr { display: block; margin: 4px auto; }
</style>
@endif
</head><body>
@if(\App\Services\Facturacion\XmlFiscal::dato($c,'entorno') === 'beta')<p class="beta">BETA · DOCUMENTO DE PRUEBA SIN VALIDEZ TRIBUTARIA</p>@endif
<header class="cabecera">@if($logoDocumento)<img src="{{ $logoDocumento }}" alt="Logo de la empresa" class="logo">@endif
@foreach($contenido['empresa'] as $linea)<p>{{ $linea }}</p>@endforeach<h1>{{ $contenido['titulo'] }}</h1><h2>{{ $contenido['referencia'] }}</h2></header><p>Fecha: {{ $contenido['fecha'] }} · Moneda: soles</p><div class="meta">@foreach($contenido['datos'] as $linea)<p>{{ $linea }}</p>@endforeach</div>
@if($compacto)
<table>
    <thead><tr><th style="width:13%">Cant.</th><th style="width:60%">Producto</th><th class="right" style="width:27%">Importe</th></tr></thead>
    <tbody>
        @foreach($contenido['lineas'] as $linea)
            <tr>
                <td>{{ $linea['cantidad'] }}</td>
                <td>{{ $linea['descripcion'] }}<br><small>S/ {{ $linea['precio'] }} c/u · {{ $linea['extra'][0] }}</small></td>
                <td class="right">{{ $linea['total'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
@else
<table><thead><tr><th>Cant.</th><th>Producto</th><th>Afectación</th><th class="right">Precio final unitario</th><th class="right">Importe</th></tr></thead><tbody>@foreach($c->detalles as $d)<tr><td>{{ \App\Support\Cantidad::mostrar($d->cantidad) }}</td><td>{{ $d->descripcion }}</td><td>{{ $d->tipo_afectacion_igv }}</td><td class="right">{{ $d->precio_unitario }}</td><td class="right">{{ $d->total }}</td></tr>@endforeach</tbody></table>
@endif
<table>@foreach($contenido['totales'] as $total)<tr><td>{{ $total['nombre'] }}</td><td class="right">S/ {{ $total['monto'] }}</td></tr>@endforeach</table><p>{{ $contenido['letras'] ?? '' }}</p><div class="meta">@foreach($contenido['avisos'] as $aviso)<p class="hash">{{ $aviso }}</p>@endforeach</div><img class="qr" src="{{ $qr }}" width="{{ $compacto ? 92 : 130 }}" height="{{ $compacto ? 92 : 130 }}" alt="Código QR del comprobante"><p>Descuentos aplicados al cobro: S/ {{ $c->descuento }}</p></body></html>
