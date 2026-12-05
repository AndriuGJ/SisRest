<?php

use App\Services\Facturacion\ApiFacturacion;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

test('envía los datos fiscales de una venta por JSON y devuelve referencias externas', function (string $tipo, string $serie) {
    $url = 'https://facturacion.example.test/api/';
    config(['services.facturacion.url' => $url]);
    Http::preventStrayRequests();
    $disco = Storage::fake('local');
    $nombre = "20123456789-{$tipo}-{$serie}-79.XML";
    $xml = $url.'xml/'.$nombre;
    $cdr = $url.'cdr/R-'.$nombre;
    Http::fake([$url => Http::response([[
        'nombre_xml' => $nombre,
        'estado' => '1',
        'codigo_error' => '',
        'mensaje_sunat' => 'El comprobante ha sido aceptado',
        'hash_cpe' => '6C8VjREHMPhdE2Gh9Uv5MekaognhuMH1vP6gcfdAA+8=',
        'xml' => $xml,
        'cdr' => $cdr,
        'base64' => '',
    ]])]);

    $datos = [
        'emisor' => ['ruc' => '20123456789'],
        'cliente' => $tipo === '01'
            ? ['tipo_documento' => '6', 'ruc' => '20987654321']
            : ['tipo_documento' => '1', 'ruc' => '60879865'],
        'cabecera' => ['tipo_comprobante' => $tipo, 'serie' => $serie, 'correlativo' => 79],
        'items' => [['item' => 1, 'codigo' => 'P-01', 'nombre' => 'Chaufa']],
    ];

    $respuesta = app(ApiFacturacion::class)->enviar($datos);

    Http::assertSent(fn (Request $solicitud): bool => $solicitud->method() === 'POST'
        && $solicitud->url() === $url
        && $solicitud->hasHeader('Content-Type', 'application/json')
        && $solicitud->data() === $datos);
    expect($respuesta)->toMatchArray(['nombre_xml' => $nombre, 'estado' => '1', 'xml' => $xml, 'cdr' => $cdr])
        ->and($respuesta['hash_cpe'])->toBe('6C8VjREHMPhdE2Gh9Uv5MekaognhuMH1vP6gcfdAA+8=')
        ->and($disco->allFiles())->toBe([]);
})->with([
    'factura' => ['01', 'F001'],
    'boleta' => ['03', 'B001'],
]);

test('un resultado ambiguo de la API se reporta sin repetir el envío', function (int $status, array $respuesta) {
    $url = 'https://facturacion.example.test/api/';
    config(['services.facturacion.url' => $url]);
    Http::preventStrayRequests();
    Http::fake([$url => Http::response($respuesta, $status)]);

    expect(fn () => app(ApiFacturacion::class)->enviar(['cabecera' => ['tipo_comprobante' => '01']]))
        ->toThrow(RuntimeException::class);

    Http::assertSentCount(1);
})->with([
    'servidor no disponible' => [503, []],
    'respuesta vacía' => [200, []],
    'enlace de archivo inseguro' => [200, [['estado' => '1', 'xml' => 'http://facturacion.example.test/xml']]],
    'más de un resultado' => [200, [['estado' => '1'], ['estado' => '1']]],
]);

test('envía RC y luego consulta CS con el mismo ticket y nombre de XML', function () {
    $url = 'https://facturacion.example.test/api/';
    config(['services.facturacion.url' => $url]);
    Http::preventStrayRequests();
    $emisor = ['ruc' => '20123456789'];
    $nombre = '20123456789-RC-20261204-1';
    $cdr = $url.'cdr/R-'.$nombre.'.XML';

    // Respuestas simuladas. Queda por confirmar la estructura que devuelve el proveedor.
    Http::fake([$url => Http::sequence()
        ->push(['ticket' => '1234567890123', 'nombre_xml' => $nombre])
        ->push([], 503)
        ->push(['cdr' => $cdr])]);

    $resumen = [
        'emisor' => $emisor,
        'cabecera' => ['tipo_comprobante' => 'RC', 'tipodoc' => 'RC', 'serie' => '20261204', 'correlativo' => 1],
        'items' => [['tipodoc' => '03', 'serie' => 'B001', 'correlativo' => '79', 'condicion' => 1]],
    ];
    $api = app(ApiFacturacion::class);
    $resultado = $api->solicitar($resumen);

    $consulta = [
        'emisor' => $emisor,
        'cabecera' => ['tipo_comprobante' => 'CS', 'ticket' => $resultado['ticket'], 'nombre_xml' => $resultado['nombre_xml']],
    ];

    expect(fn () => $api->solicitar($consulta))->toThrow(RuntimeException::class);
    expect($api->solicitar($consulta))->toBe(['cdr' => $cdr]);

    Http::assertSentCount(3);
    expect(Http::recorded()->map(fn (array $intercambio): array => $intercambio[0]->data())->all())
        ->toBe([$resumen, $consulta, $consulta]);
});
