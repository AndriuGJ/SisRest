<?php

use App\Jobs\EnviarComprobanteSunat;
use App\Livewire\Facturacion\ComprobantePantalla;
use App\Livewire\Facturacion\Comprobantes;
use App\Livewire\Facturacion\ConfiguracionFiscal;
use App\Livewire\Facturacion\EmisionCobro;
use App\Livewire\Facturacion\ResumenesDiarios;
use App\Livewire\Impresion\DocumentosImpresion;
use App\Models\Caja;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Comprobante;
use App\Models\ConfiguracionFacturacion;
use App\Models\Empresa;
use App\Models\MedioPago;
use App\Models\Mesa;
use App\Models\MovimientoCaja;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\ResumenDiario;
use App\Models\ResumenDiarioDetalle;
use App\Models\SerieComprobante;
use App\Models\TipoDocumentoIdentidad;
use App\Models\TurnoCaja;
use App\Models\User;
use App\Services\Cajas\GestionCajas;
use App\Services\Cobros\GestionCobros;
use App\Services\Facturacion\CalculoTributario;
use App\Services\Facturacion\ConfigurarFacturacion;
use App\Services\Facturacion\DatosApiFacturacion;
use App\Services\Facturacion\EmitirComprobante;
use App\Services\Facturacion\EnviarComprobante;
use App\Services\Facturacion\FalloSunat;
use App\Services\Facturacion\GestionResumenes;
use App\Services\Facturacion\IdentidadComprobante;
use App\Services\Facturacion\ImportarResumenesHistoricos;
use App\Services\Facturacion\ModalidadBoletas;
use App\Services\Facturacion\ProgramarEnvioSunat;
use App\Services\Facturacion\RepresentacionFiscal;
use App\Services\Impresion\ImpresionOperativa;
use App\Services\Impresion\TicketOperativo;
use App\Services\Impresion\TransporteEscPos;
use App\Services\Pos\ConfirmarPedido;
use App\Services\Pos\GestionPedidos;
use Database\Seeders\EjemploInventarioSeeder;
use Database\Seeders\RolesPermisosSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;

function cuentaFiscal(User $actor, TurnoCaja $turno, array $productos, ?Mesa $mesa = null, ?string $envio = null): Pedido
{
    $pedido = app(GestionPedidos::class)->abrir($actor, $turno->id, (string) Str::uuid(), ['modalidad' => $envio !== null ? 'delivery' : ($mesa ? 'mesa' : 'rapida'),
        'mesaId' => $mesa ? (string) $mesa->id : '', 'mozoId' => (string) $actor->id, 'comensales' => '', 'observaciones' => '', 'destinatario' => 'Cliente delivery', 'telefono' => '999888777', 'direccion' => 'Av. Prueba 123', 'referencia' => '', 'costoEnvio' => $envio ?? '0'])->refresh();
    $filas = [];
    foreach ($productos as $id => $cantidad) {
        $filas['n-'.$id] = ['detalleId' => '', 'productoId' => (string) $id, 'cantidad' => (string) $cantidad, 'nota' => ''];
    }
    app(GestionPedidos::class)->guardar($actor, $pedido->id, $turno->id, GestionPedidos::huella($pedido), ['clienteId' => '', 'comensales' => '', 'observaciones' => ''], $filas);
    app(ConfirmarPedido::class)->confirmar($actor, $pedido->id, $turno->id, GestionPedidos::huella($pedido->fresh()), (string) Str::uuid());

    return $pedido->fresh();
}
function seleccionFiscal(Pedido $pedido, ?array $porProducto = null): array
{
    $filas = [];
    foreach ($pedido->detalles()->whereNull('detalle_padre_id')->where('estado', 'confirmado')->get() as $detalle) {
        $cantidad = $porProducto === null ? bcsub($detalle->cantidad, $detalle->cantidad_cobrada, 0) : (string) ($porProducto[$detalle->producto_id] ?? '0');
        if ($cantidad !== '0') {
            $filas['d-'.$detalle->id] = ['detalleId' => (string) $detalle->id, 'cantidad' => $cantidad];
        }
    }

    return $filas;
}
function pagoFiscal(string $codigo, string $monto, string $entregado = '', string $referencia = ''): array
{
    return ['medioId' => (string) MedioPago::where('codigo', $codigo)->firstOrFail()->id, 'monto' => $monto, 'entregado' => $entregado, 'referencia' => $referencia];
}
function datosFiscal(array $cambios = []): array
{
    return array_replace(['clienteId' => '', 'grupoPagador' => '', 'incluirEnvio' => false], $cambios);
}
function realizarCobroFiscal(User $actor, Pedido $pedido, TurnoCaja $turno, array $seleccion, array $pagos, array $datos = []): Cobro
{
    $datos = datosFiscal($datos);
    $plan = app(GestionCobros::class)->previsualizar($actor, $pedido->id, $turno->id, $datos, $seleccion, $pagos);

    return app(GestionCobros::class)->cobrar($actor, $pedido->id, $turno->id, (string) Str::uuid(), $plan['huella'], $datos, $seleccion, $pagos);
}

function fiscalCliente(string $tipo = '03'): array
{
    return ['serieId' => SerieComprobante::where('serie', $tipo === '01' ? 'F001' : 'B001')->where('entorno', 'beta')->firstOrFail()->id, 'tipo' => $tipo === '01' ? '6' : '0', 'numero' => $tipo === '01' ? '20131312955' : '', 'nombre' => 'Cliente & Prueba', 'direccion' => 'Av. Prueba 100'];
}
function emitirFiscal(Cobro $cobro, User $actor, string $tipo = '03', ?string $clave = null, array $afectaciones = []): Comprobante
{
    $filas = $cobro->detalles()->pluck('id')->mapWithKeys(fn ($id) => [$id => '10'])->all();
    if (bccomp($cobro->cargo_envio, '0', 2) > 0) {
        $filas['envio'] = '10';
    }

    return app(EmitirComprobante::class)->emitir($actor, $cobro->id, $clave ?? (string) Str::uuid(), fiscalCliente($tipo), array_replace($filas, $afectaciones), ConfigurarFacturacion::version(Empresa::firstOrFail(), ConfiguracionFacturacion::firstOrFail()));
}
function zipCdrFiscal(Comprobante $c, string $nombre, string $codigo = '0', string $ruc = '20131312955', string $referencia = '', bool $observado = false, string $nota = 'Observación de prueba'): string
{
    $referencia = $referencia ?: (str_contains($nombre, '-RC-') ? substr($nombre, 12) : IdentidadComprobante::numero($c));
    $xml = '<?xml version="1.0"?><ApplicationResponse xmlns="urn:oasis:names:specification:ubl:schema:xsd:ApplicationResponse-2" xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2" xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">'.($observado ? '<cbc:Note>'.htmlspecialchars($nota, ENT_XML1).'</cbc:Note>' : '').'<cac:ReceiverParty><cac:PartyIdentification><cbc:ID>'.$ruc.'</cbc:ID></cac:PartyIdentification></cac:ReceiverParty><cac:DocumentResponse><cac:Response><cbc:ReferenceID>'.$referencia.'</cbc:ReferenceID><cbc:ResponseCode>'.$codigo.'</cbc:ResponseCode><cbc:Description>Respuesta de prueba</cbc:Description></cac:Response></cac:DocumentResponse></ApplicationResponse>';
    $file = tempnam(sys_get_temp_dir(), 'test-cdr');
    $zip = new ZipArchive;
    $zip->open($file, ZipArchive::OVERWRITE);
    $zip->addFromString('R-'.$nombre.'.xml', $xml);
    $zip->close();
    $bytes = file_get_contents($file);
    unlink($file);

    return $bytes;
}

beforeEach(function () {
    config(['services.facturacion.url' => 'https://facturacion.example.test/api/', 'services.facturacion.entorno' => 'beta']);
    Http::preventStrayRequests();
    $this->seed([RolesPermisosSeeder::class, EjemploInventarioSeeder::class]);
    Storage::fake('local');
    $this->actor = User::factory()->create();
    $this->actor->assignRole('administrador');
    $this->actingAs($this->actor);
    $this->turno = app(GestionCajas::class)->abrir($this->actor, Caja::firstOrFail()->id, $this->actor->id, '100', '', (string) Str::uuid());
    $this->producto = Producto::where('codigo', 'EJ-GASEOSA')->firstOrFail();
    $this->producto->articulo->update(['stock_actual' => '100']);
    $pedido = cuentaFiscal($this->actor, $this->turno, [$this->producto->id => 2]);
    $total = bcmul($this->producto->precio_venta, '2', 2);
    $this->cobro = realizarCobroFiscal($this->actor, $pedido, $this->turno, seleccionFiscal($pedido), ['p1' => pagoFiscal('efectivo', $total, $total)]);
    Empresa::firstOrFail()->update(['ruc' => '20131312955', 'razon_social' => 'Restaurante & Prueba SAC', 'direccion' => 'Av. Prueba 100', 'ubigeo' => '150101', 'departamento' => 'LIMA', 'provincia' => 'LIMA', 'distrito' => 'LIMA']);
    ConfiguracionFacturacion::firstOrFail()->update(['modalidad_boletas_beta' => 'resumen_diario', 'habilitada' => true, 'entorno' => 'beta', 'usuario_sol' => 'MODDATOS', 'clave_sol' => 'moddatos', 'tasa_impuesto' => '18', 'vigente_desde' => now('America/Lima')->toDateString()]);
    SerieComprobante::whereIn('serie', ['F001', 'B001'])->update(['activo' => true]);
});

test('registers an immutable invoice for API emission from a confirmed charge without changing money or stock', function () {
    $movimientos = MovimientoCaja::count();
    $inventario = MovimientoInventario::count();
    $c = emitirFiscal($this->cobro, $this->actor, '01');
    expect($c->total)->toBe($this->cobro->total)->and($c->estado_sunat->value)->toBe('pendiente')->and($c->correlativo)->toBe(1);
    expect($c->xml_ruta)->toBeNull()->and($c->hash_documento)->toBeNull()
        ->and(IdentidadComprobante::dato($c, 'proveedor'))->toBe('api');
    Http::assertNothingSent();
    expect(bcadd($c->valor_venta, $c->impuestos, 2))->toBe($c->total);
    Empresa::firstOrFail()->update(['razon_social' => 'Nombre cambiado']);
    expect($c->fresh()->emisor['razon_social'])->toBe('Restaurante & Prueba SAC');
    expect(MovimientoCaja::count())->toBe($movimientos)->and(MovimientoInventario::count())->toBe($inventario);
    $same = emitirFiscal($this->cobro, $this->actor, '01');
    expect($same->id)->toBe($c->id)->and(Comprobante::count())->toBe(1)->and($c->serie->fresh()->ultimo_correlativo)->toBe(1);
});

test('refuses disabled billing invalid receivers and revoked permissions before allocating a number', function () {
    ConfiguracionFacturacion::firstOrFail()->update(['habilitada' => false]);
    expect(fn () => emitirFiscal($this->cobro, $this->actor))->toThrow(ValidationException::class);
    ConfiguracionFacturacion::firstOrFail()->update(['habilitada' => true]);
    $datos = fiscalCliente('01');
    $datos['numero'] = '11111111111';
    expect(fn () => app(EmitirComprobante::class)->emitir($this->actor, $this->cobro->id, (string) Str::uuid(), $datos, [$this->cobro->detalles->first()->id => '10'], ConfigurarFacturacion::version(Empresa::firstOrFail(), ConfiguracionFacturacion::firstOrFail())))->toThrow(ValidationException::class);
    $this->actor->update(['activo' => false]);
    $this->get(route('comprobantes.emitir', $this->cobro))->assertRedirect();
    expect(Comprobante::count())->toBe(0)->and(SerieComprobante::where('serie', 'F001')->first()->ultimo_correlativo)->toBe(0);
});

test('keeps final prices and calculates configured tax and discounts with decimal arithmetic', function () {
    $d = $this->cobro->detalles->first();
    $d->update(['subtotal' => '118.00', 'precio_unitario' => '59.00', 'descuento' => '11.80', 'total' => '106.20']);
    $this->cobro->update(['subtotal' => '118.00', 'descuento_productos' => '11.80', 'total' => '106.20']);
    $r = app(CalculoTributario::class)->calcular($this->cobro, '18.0000', [$d->id => '10']);
    expect($r['valor_venta'])->toBe('90.00')->and($r['impuestos'])->toBe('16.20')->and($r['lineas'][0]['descuento'])->toBe('10.00')->and($r['total'])->toBe('106.20');
    $r = app(CalculoTributario::class)->calcular($this->cobro, '10.5000', [$d->id => '10']);
    expect(bcadd($r['valor_venta'], $r['impuestos'], 2))->toBe('106.20');
    $r = app(CalculoTributario::class)->calcular($this->cobro, '18.0000', [$d->id => '20']);
    expect($r['exoneradas'])->toBe('106.20')->and($r['impuestos'])->toBe('0.00');
});

test('requires an explicit free transfer classification without adding its tax to the customer total', function () {
    $d = $this->cobro->detalles->first();
    $d->update(['subtotal' => '118.00', 'precio_unitario' => '59.00', 'descuento' => '118.00', 'total' => '0.00', 'es_cortesia' => true]);
    $this->cobro->update(['total' => '0.00']);
    expect(fn () => app(CalculoTributario::class)->calcular($this->cobro, '18.0000', [$d->id => '10']))->toThrow(ValidationException::class);
    $r = app(CalculoTributario::class)->calcular($this->cobro, '18.0000', [$d->id => '13']);
    expect($r['gratuitas'])->toBe('100.00')->and($r['igv_gratuitas'])->toBe('18.00')->and($r['impuestos'])->toBe('0.00')->and($r['total'])->toBe('0.00');
});

test('protects fiscal screens downloads and private credentials from other users', function () {
    $c = emitirFiscal($this->cobro, $this->actor);
    $this->get(route('comprobantes.ver', $c))->assertOk()->assertSee('BETA')
        ->assertSee('Ver cobro original')->assertSee(route('ventas.cobro', $this->cobro))
        ->assertDontSee(route('pos.cobro', $this->cobro));
    $this->get(route('comprobantes.archivo', [$c, 'xml']))->assertNotFound();
    $this->get(route('comprobantes.archivo', [$c, 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
    $compacto = $this->get(route('comprobantes.archivo', [$c, 'pdf-80mm']))
        ->assertOk()->assertHeader('content-type', 'application/pdf')
        ->assertDownload(IdentidadComprobante::nombre($c).'-80mm.pdf');
    expect($compacto->getContent())->toStartWith('%PDF-')->toContain('/MediaBox [0.000 0.000 226.772');

    Livewire::test(ConfiguracionFiscal::class)->assertSet('facturacion.usuario_sol', '')->assertSet('facturacion.clave_sol', '');
    $user = User::factory()->create();
    $user->assignRole('cajero');
    $this->actingAs($user);
    $this->get(route('comprobantes.ver', $c))->assertForbidden();
    $this->get(route('comprobantes.archivo', [$c, 'xml']))->assertForbidden();
    $this->get(route('comprobantes.archivo', [$c, 'pdf-80mm']))->assertForbidden();
    $this->get(route('configuracion.facturacion'))->assertForbidden();
    expect(ConfiguracionFacturacion::first()->toArray())->not->toHaveKeys(['clave_sol', 'clave_certificado', 'certificado_ruta', 'usuario_sol']);
});

test('requires confirmation and revalidation before emitting from Livewire', function () {
    $component = Livewire::test(EmisionCobro::class, ['cobro' => $this->cobro]);
    $component->call('emitir')->assertHasErrors('facturacion');
    $component->call('solicitarEmision')->assertDispatched('app:confirm')->set('nombre', 'Cliente cambiado')->call('emitir')->assertHasErrors('facturacion');
    expect(Comprobante::count())->toBe(0);
    $component->call('solicitarEmision')->call('emitir')->assertRedirect();
    expect(Comprobante::count())->toBe(1);
});

test('prepares a WhatsApp message with the registered fiscal recipient and lets the operator replace the phone', function () {
    Cliente::create([
        'tipo' => 'empresa',
        'tipo_documento_identidad_id' => TipoDocumentoIdentidad::where('codigo', '6')->firstOrFail()->id,
        'numero_documento' => '20131312955',
        'nombre' => 'Cliente de prueba',
        'telefono' => '987 654 321',
    ]);
    $comprobante = emitirFiscal($this->cobro, $this->actor, '01');
    $numeroFiscal = IdentidadComprobante::numero($comprobante);

    $componente = Livewire::test(ComprobantePantalla::class, ['comprobante' => $comprobante])
        ->call('abrirWhatsapp')
        ->assertSet('telefonoWhatsapp', '987 654 321')
        ->call('prepararWhatsapp')
        ->assertHasNoErrors()
        ->assertSet('telefonoWhatsapp', '+51987654321')
        ->assertSee('Abrir WhatsApp y descargar PDF');

    expect(rawurldecode($componente->get('enlaceWhatsapp')))
        ->toStartWith('https://wa.me/51987654321?text=')
        ->toContain($numeroFiscal, 'Documento de prueba sin validez tributaria.');

    $componente->call('cambiarTelefonoWhatsapp')
        ->set('telefonoWhatsapp', '123')
        ->call('prepararWhatsapp')
        ->assertHasErrors('telefonoWhatsapp')
        ->assertSet('enlaceWhatsapp', null)
        ->set('telefonoWhatsapp', '+1 (202) 555-0123')
        ->call('prepararWhatsapp')
        ->assertHasNoErrors()
        ->assertSet('telefonoWhatsapp', '+12025550123');
});

test('prints fiscal documents with their own permission history and QR through the shared print service', function () {
    $c = emitirFiscal($this->cobro, $this->actor);
    $impresora = $this->turno->caja->impresora;
    $impresora->update(['activo' => true, 'host' => '192.168.1.55']);
    $component = Livewire::test(DocumentosImpresion::class, ['comprobante' => $c]);
    $component->assertSee('Imprimir comprobante electrónico');
    $solicitud = ['tipo' => 'comprobante', 'id' => $c->id, 'caja' => $this->turno->caja_id, 'area' => 0];
    $this->mock(TransporteEscPos::class)->shouldReceive('enviar')->once();
    $s = app(ImpresionOperativa::class);
    $plan = $s->previsualizar($this->actor, $solicitud);
    expect($plan['contenido']['qr'])->toBe(app(RepresentacionFiscal::class)->qr($c));

    $job = $s->imprimir($this->actor, $solicitud, 0, '', (string) Str::uuid(), $plan['huella']);
    expect($job->tipo->value)->toBe('comprobante')->and($job->documento_type)->toBe(Comprobante::class);
    $bytes = app(TicketOperativo::class)->generar('prueba', $plan['contenido']['qr']);
    expect($bytes)->toContain("\x1d(k");
});

function datosConfiguracionFiscal(): array
{
    $empresa = Empresa::firstOrFail();
    $datos = [];
    foreach (['ruc', 'razon_social', 'nombre_comercial', 'direccion', 'ubigeo', 'departamento', 'provincia', 'distrito', 'telefono', 'correo'] as $campo) {
        $datos[$campo] = (string) ($empresa->$campo ?? '');
    }

    return $datos;
}
function opcionesConfiguracionFiscal(array $cambios = []): array
{
    return array_replace(['habilitada' => true, 'entorno' => 'beta', 'tasa_impuesto' => '18', 'vigente_desde' => now('America/Lima')->toDateString(), 'vigente_hasta' => '', 'usuario_sol' => '', 'clave_sol' => '', 'clave_certificado' => '', 'confirmarProduccion' => false], $cambios);
}

test('stores credentials encrypted without showing them and rejects stale configuration updates', function () {
    $e = Empresa::firstOrFail();
    $c = ConfiguracionFacturacion::firstOrFail();
    $version = ConfigurarFacturacion::version($e, $c);
    app(ConfigurarFacturacion::class)->guardar($this->actor, $version, datosConfiguracionFiscal(), opcionesConfiguracionFiscal(['clave_sol' => 'secret-new-sol']), null);
    expect($c->fresh()->clave_sol)->toBe('secret-new-sol')->and($c->fresh()->getRawOriginal('clave_sol'))->not->toBe('secret-new-sol');
    expect(fn () => app(ConfigurarFacturacion::class)->guardar($this->actor, $version, datosConfiguracionFiscal(), opcionesConfiguracionFiscal(), null))->toThrow(ValidationException::class);
    $snapshot = Livewire::test(ConfiguracionFiscal::class)->assertSet('facturacion.clave_sol', '')->html();
    expect(json_encode($snapshot))->not->toContain('secret-new-sol');
});

test('requires fresh SOL credentials explicit confirmation and an API configured for production', function () {
    $version = ConfigurarFacturacion::version(Empresa::firstOrFail(), ConfiguracionFacturacion::firstOrFail());
    $servicio = app(ConfigurarFacturacion::class);
    $datos = datosConfiguracionFiscal();
    $opciones = opcionesConfiguracionFiscal(['entorno' => 'produccion', 'usuario_sol' => 'PRUEBA', 'clave_sol' => 'new-sol']);
    expect(fn () => $servicio->guardar($this->actor, $version, $datos, $opciones))->toThrow(ValidationException::class);
    $opciones['confirmarProduccion'] = true;
    expect(fn () => $servicio->guardar($this->actor, $version, $datos, $opciones))->toThrow(ValidationException::class);
    config(['services.facturacion.entorno' => 'produccion']);
    expect(fn () => $servicio->guardar($this->actor, $version, $datos, array_replace($opciones, ['clave_sol' => ''])))->toThrow(ValidationException::class);
    $servicio->guardar($this->actor, $version, $datos, $opciones);
    expect(ConfiguracionFacturacion::firstOrFail()->entorno->value)->toBe('produccion')
        ->and(ConfiguracionFacturacion::firstOrFail()->certificado_ruta)->toBeNull();
});

test('separates production and beta series and allows a real document after a beta trial', function () {
    $beta = emitirFiscal($this->cobro, $this->actor);
    app(ConfigurarFacturacion::class)->crearSerie($this->actor, 'produccion', '03', 'B001', '10');
    $serie = SerieComprobante::where('entorno', 'produccion')->firstOrFail();
    app(ConfigurarFacturacion::class)->estadoSerie($this->actor, $serie->id, true);
    config(['services.facturacion.entorno' => 'produccion']);
    ConfiguracionFacturacion::first()->update(['entorno' => 'produccion']);
    $receptor = fiscalCliente();
    $receptor['serieId'] = $serie->id;
    $c = app(EmitirComprobante::class)->emitir($this->actor, $this->cobro->id, (string) Str::uuid(), $receptor, [$this->cobro->detalles->first()->id => '10'], ConfigurarFacturacion::version(Empresa::firstOrFail(), ConfiguracionFacturacion::firstOrFail()));
    expect($c->correlativo)->toBe(11)->and($c->entorno)->toBe('produccion')->and($beta->fresh()->serie->ultimo_correlativo)->toBe(1)->and($this->cobro->comprobantes()->count())->toBe(2);
    $this->get(route('pos.cobro', $this->cobro))->assertSee(route('comprobantes.ver', $c), false);
});

test('rejects a changed tax configuration after the cashier confirmed the emission', function () {
    $component = Livewire::test(EmisionCobro::class, ['cobro' => $this->cobro])->call('solicitarEmision');
    ConfiguracionFacturacion::first()->update(['tasa_impuesto' => '10.5']);
    $component->call('emitir')->assertHasErrors('facturacion');
    expect(Comprobante::count())->toBe(0);
});

test('checks the identity threshold and refuses tax emission after a confirmed refund', function () {
    $this->cobro->update(['total' => '701.00']);
    $this->cobro->pagos()->first()->update(['monto' => '701.00', 'monto_entregado' => '701.00']);
    $this->cobro->detalles()->first()->update(['subtotal' => '701.00', 'total' => '701.00']);
    expect(fn () => emitirFiscal($this->cobro, $this->actor))->toThrow(ValidationException::class);
    $this->cobro->devoluciones()->create(['codigo' => 'DEV-FISCAL', 'autorizado_por' => $this->actor->id, 'usuario_id' => $this->actor->id, 'turno_caja_id' => $this->turno->id, 'estado' => 'confirmada', 'moneda' => 'PEN', 'total' => '1.00', 'motivo' => 'Prueba de devolución', 'clave_idempotencia' => (string) Str::uuid()]);
    expect(fn () => emitirFiscal($this->cobro, $this->actor, '01'))->toThrow(ValidationException::class);
    expect(Comprobante::count())->toBe(0);
});

test('boletas without customer address keep an empty address in the API payload', function () {
    Livewire::test(EmisionCobro::class, ['cobro' => $this->cobro])->call('solicitarEmision')->call('emitir')->assertHasNoErrors();
    $c = Comprobante::firstOrFail();
    $datos = app(DatosApiFacturacion::class)->venta($c, ConfiguracionFacturacion::firstOrFail());
    expect($datos['cliente']['direccion'])->toBe('');
});

test('fiscal thermal documents share the compact layout without losing fiscal identity totals or QR', function (string $tipo, int $ancho, int $columnas) {
    $this->cobro->pagos()->firstOrFail()->update(['monto_entregado' => '20.00', 'vuelto' => '8.00']);
    $c = emitirFiscal($this->cobro, $this->actor, $tipo);
    expect($c->detalles()->firstOrFail()->codigo_producto)->toBe('EJ-GASEOSA');
    $c->update(['hash_documento' => 'hash-de-prueba']);
    $representacion = app(RepresentacionFiscal::class);
    $contenido = $representacion->contenido($c);
    $texto = app(TicketOperativo::class)->texto($contenido, $ancho);
    expect($texto)->toContain($tipo === '01' ? 'FACTURA ELECTRONICA' : 'BOLETA DE VENTA ELECTRONICA', 'DETALLE DE CONSUMO', 'P.U.', 'IMP.', 'IGV / IPM', 'TOTAL', 'SUNAT:', 'Hash:', 'BETA - PRUEBA SIN VALIDEZ', 'FORMA DE PAGO: CONTADO', 'MONEDA: SOLES', 'HORA:', 'www.sunat.gob.pe', 'Op. gravadas')->not->toContain('Precio unitario:')
        ->and($contenido['qr'])->toBe($representacion->qr($c))->and(last($contenido['totales']))->toBe(['nombre' => 'IMPORTE TOTAL', 'monto' => $c->total]);
    expect($texto)->toMatch('/^2 +Gaseosa(?: \(ejemplo\))? +6\.00 +12\.00$/m')
        ->not->toContain('Afectacion IGV:', '6.000000', '2 x Gaseosa');
    expect($texto)->not->toContain('EJ-GASEOSA');
    $contenido['lineas'][0]['extra'][] = 'Código: EJ-GASEOSA';
    expect(app(TicketOperativo::class)->texto($contenido, $ancho))->not->toContain('EJ-GASEOSA');
    expect(substr_count($texto, 'P.U.'))->toBe(1);
    expect($texto)->toMatch('/IMPORTE TOTAL +S\/ 12\.00\n-+\nRECIBIDO \(EFEC\): +S\/ 20\.00\nVUELTO: +S\/ 8\.00\n-+\nSON/');
    foreach (explode("\n", $texto) as $linea) {
        expect(strlen($linea))->toBeLessThanOrEqual($columnas);
    }
    $bytes = app(TicketOperativo::class)->generar($texto, $contenido['qr'], null, null, $ancho);
    expect(str_contains($bytes, "\x1d(k"))->toBeTrue();
})->with(['03', '01'])->with([[58, 32], [80, 48]]);

test('fiscal emission omits an overlong optional catalogue code and retains the item description', function () {
    $this->producto->update(['codigo' => str_repeat('P', 31)]);

    $c = emitirFiscal($this->cobro, $this->actor);
    $datos = app(DatosApiFacturacion::class)->venta($c, ConfiguracionFacturacion::firstOrFail());
    expect($c->detalles()->firstOrFail()->codigo_producto)->toBe('');
    expect($datos['items'][0])->toMatchArray(['codigo' => 0, 'nombre' => 'Gaseosa (ejemplo)']);
});

test('offline diagnostics enforce active user permissions and require explicit environment', function () {
    emitirFiscal($this->cobro, $this->actor, '01');
    $user = User::factory()->create();
    $this->artisan('facturacion:diagnosticar', ['numero' => 'F001-1', '--entorno' => 'beta', '--usuario' => $user->id])->expectsOutputToContain('no está autorizado')->assertFailed();
    $this->artisan('facturacion:diagnosticar', ['numero' => 'F001-1', '--usuario' => $this->actor->id])->assertFailed();
    $this->actor->update(['activo' => false]);
    $this->artisan('facturacion:diagnosticar', ['numero' => 'F001-1', '--entorno' => 'beta', '--usuario' => $this->actor->id])->assertFailed();
});

function otraBoletaResumenFiscal(object $test): Comprobante
{
    $p = cuentaFiscal($test->actor, $test->turno, [$test->producto->id => 1]);
    $total = $test->producto->precio_venta;
    $cobro = realizarCobroFiscal($test->actor, $p, $test->turno, seleccionFiscal($p), ['p1' => pagoFiscal('efectivo', $total, $total)]);

    return emitirFiscal($cobro, $test->actor);
}

test('formats eight digits centrally while future XML filenames QR and summary references keep one fiscal identity', function () {
    $c = emitirFiscal($this->cobro, $this->actor, '01');
    expect($c->correlativo)->toBe(1)->and(IdentidadComprobante::numero($c))->toBe('F001-00000001')->and(IdentidadComprobante::numeroFiscal($c))->toBe('F001-00000001')
        ->and(IdentidadComprobante::nombre($c))->toBe('20131312955-01-F001-00000001')
        ->and(app(RepresentacionFiscal::class)->qr($c))->toContain('|F001|00000001|');
    $this->get(route('comprobantes.ver', $c))->assertOk()->assertSee('F001-00000001');
    Livewire::test(Comprobantes::class)->set('buscar', 'F001-1')->assertSee('F001-00000001')->set('buscar', 'F001-00000001')->assertSee('F001-00000001');
    $this->artisan('facturacion:diagnosticar', ['numero' => 'F001-00000001', '--entorno' => 'beta', '--usuario' => $this->actor->id])->assertSuccessful();
});

test('continues series counters and never changes a historical signed identity for display padding', function () {
    SerieComprobante::where('serie', 'B001')->update(['ultimo_correlativo' => 43]);
    $c = emitirFiscal($this->cobro, $this->actor);
    expect($c->correlativo)->toBe(44)->and(IdentidadComprobante::numero($c))->toBe('B001-00000044');
    // Build a legacy fixture using the pre-change identity; the application never mutates it on read.
    $snapshot = $c->configuracion_tributaria;
    unset($snapshot['correlativo_xml'], $snapshot['proveedor']);
    $c->configuracion_tributaria = $snapshot;
    $xml = '<legacy-signed-document/>';
    $ruta = 'comprobantes/beta/'.$c->clave_idempotencia.'/'.IdentidadComprobante::nombre($c).'.xml';
    Storage::disk('local')->put($ruta, $xml);
    $snapshot['xml_sha256'] = hash('sha256', $xml);
    $c->update(['xml_ruta' => $ruta, 'configuracion_tributaria' => $snapshot]);
    $antes = $c->refresh()->getAttributes();
    $this->get(route('comprobantes.ver', $c))->assertOk()->assertSee('B001-00000044')->assertSee('Identidad fiscal original: B001-44');
    expect(IdentidadComprobante::nombre($c))->toBe('20131312955-03-B001-44')->and(app(RepresentacionFiscal::class)->qr($c))->toContain('|B001|44|')
        ->and(Storage::disk('local')->get($ruta))->toBe($xml)->and($c->fresh()->getAttributes())->toBe($antes);
    $this->get(route('comprobantes.archivo', [$c, 'xml']))->assertDownload(basename($ruta));
    expect(app(GestionResumenes::class)->elegibles($this->actor)->whereKey($c->id)->exists())->toBeFalse();
});

test('reserves multiple summary lines once with idempotent membership', function () {
    $a = emitirFiscal($this->cobro, $this->actor);
    $b = otraBoletaResumenFiscal($this);
    $service = app(GestionResumenes::class);
    $clave = (string) Str::uuid();
    $r = $service->generar($this->actor, [$b->id, $a->id], $clave);
    $datos = app(DatosApiFacturacion::class)->resumen($r, ConfiguracionFacturacion::firstOrFail());
    expect(array_column($datos['items'], 'correlativo'))->toBe(['1', '2'])
        ->and($r->xml_ruta)->toBeNull()->and($r->total)->toBe(bcadd($a->total, $b->total, 2));
    $same = $service->generar($this->actor, [$a->id, $b->id], $clave);
    expect($same->id)->toBe($r->id)->and($r->detalles()->count())->toBe(2)->and($r->eventos()->count())->toBe(1)
        ->and($a->fresh()->estado_sunat->value)->toBe('pendiente');
    expect(fn () => $service->generar($this->actor, [$a->id], $clave))->toThrow(ValidationException::class);
    expect(fn () => $service->generar($this->actor, [$a->id], (string) Str::uuid()))->toThrow(ValidationException::class);
    app(EnviarComprobante::class)->enviar($this->actor, $a->id);
    expect($a->envios()->count())->toBe(0);
});

test('summary generation rejects ineligible mixed or tampered boletas atomically', function (string $caso) {
    $a = emitirFiscal($this->cobro, $this->actor);
    $b = otraBoletaResumenFiscal($this);
    match ($caso) {
        'fecha' => $b->update(['fecha_emision' => $b->fecha_emision->subDay()]),
        'entorno' => $b->update(['entorno' => 'produccion']),
        'ruc' => $b->update(['emisor' => [...$b->emisor, 'ruc' => '20999999999']]),
        'proveedor' => $b->update(['configuracion_tributaria' => Arr::except($b->configuracion_tributaria, ['proveedor'])]),
        'estado' => $b->update(['estado_sunat' => 'aceptado']),
        'plazo' => $a->update(['fecha_emision' => $a->fecha_emision->subDays(8)]),
    };
    expect(fn () => app(GestionResumenes::class)->generar($this->actor, [$a->id, $b->id], (string) Str::uuid()))->toThrow(ValidationException::class);
    expect(ResumenDiario::count())->toBe(0)->and(ResumenDiarioDetalle::count())->toBe(0);
})->with(['fecha', 'entorno', 'ruc', 'proveedor', 'estado', 'plazo']);

test('historical RC linking preserves the exact pending ticket files hashes states and original history idempotently', function () {
    $c = emitirFiscal($this->cobro, $this->actor);
    $snapshot = $c->configuracion_tributaria;
    unset($snapshot['correlativo_xml']);
    $c->update(['emisor' => [...$c->emisor, 'ruc' => '20568780681'], 'configuracion_tributaria' => $snapshot, 'estado_sunat' => 'enviado']);
    $nombre = '20568780681-RC-20261126-1';
    $ruta = 'comprobantes/beta/'.$c->clave_idempotencia.'/'.$nombre.'.xml';
    Storage::disk('local')->put($ruta, '<historical signed fixture unchanged/>');
    $envio = $c->envios()->create(['intento' => 1, 'estado' => 'enviado', 'ticket' => 'TICKET-HISTORICO-PRUEBA', 'xml_nombre' => $nombre, 'xml_ruta' => $ruta, 'xml_sha256' => hash('sha256', '<historical signed fixture unchanged/>'), 'iniciado_at' => now(), 'finalizado_at' => now(), 'usuario_id' => $this->actor->id, 'diagnostico_consulta' => ['tipo' => 'http_sin_cabeceras', 'categoria' => 'transporte_http', 'mensaje' => 'Diagnóstico histórico', 'codigo_sunat' => null, 'estado_http' => null], 'mensaje' => 'Ticket recibido, sin CDR.']);
    $original = $envio->refresh()->getAttributes();
    $documento = $c->fresh()->getAttributes();
    $importador = app(ImportarResumenesHistoricos::class);
    $importador->importar();
    $r = ResumenDiario::sole();
    $projection = $r->getAttributes();
    $importador->importar();
    expect($envio->fresh()->getAttributes())->toBe($original)->and($c->fresh()->getAttributes())->toBe($documento)
        ->and($r->fresh()->getAttributes())->toBe($projection)->and($r->fresh()->nombre)->toBe($nombre)
        ->and($r->fresh()->ticket === 'TICKET-HISTORICO-PRUEBA')->toBeTrue()->and($r->fresh()->estado)->toBe('enviado')
        ->and($r->eventos()->count())->toBe(1)->and(Storage::disk('local')->get($ruta))->toBe('<historical signed fixture unchanged/>');
    app(GestionResumenes::class)->enviar($this->actor, $r->id);
    Http::assertNothingSent();
    $this->get(route('resumenes.ver', $r))->assertOk()->assertSee($nombre);
    $this->get(route('resumenes.archivo', [$r, 'xml']))->assertDownload($nombre.'.xml');
});

test('summary permissions protect lists details downloads mutation and reviewed Livewire target identities', function () {
    $a = emitirFiscal($this->cobro, $this->actor);
    $b = otraBoletaResumenFiscal($this);
    $component = Livewire::test(ResumenesDiarios::class)->set('formulario', true)->set('seleccion', [(string) $a->id, (string) $b->id])->call('revisarGeneracion')->assertHasNoErrors();
    expect(fn () => Livewire::test(ResumenesDiarios::class)->set('revisadas', [$a->id]))->toThrow(CannotUpdateLockedPropertyException::class);
    $component->set('seleccion', [(string) $a->id])->call('generar')->assertHasNoErrors();
    $r = ResumenDiario::sole();
    expect($r->detalles()->count())->toBe(2);
    $this->get(route('resumenes.index'))->assertOk()->assertSee($r->nombre);
    $this->get(route('resumenes.ver', $r))->assertOk()->assertSee('B001-00000001')->assertSee('B001-00000002');
    $otro = User::factory()->create();
    $otro->assignRole('cajero');
    $this->actingAs($otro);
    $this->get(route('resumenes.index'))->assertOk()->assertDontSee($r->nombre);
    $this->get(route('resumenes.ver', $r))->assertForbidden();
    $this->get(route('resumenes.archivo', [$r, 'xml']))->assertForbidden();
    expect(fn () => app(GestionResumenes::class)->enviar($otro, $r->id))->toThrow(HttpException::class);
    $otro->syncRoles([]);
    expect(fn () => app(GestionResumenes::class)->generar($otro, [$a->id], (string) Str::uuid()))->toThrow(AuthorizationException::class);
});

test('summary form selects every eligible invoice at once from the header checkbox and drops the selection when the date changes', function () {
    $a = emitirFiscal($this->cobro, $this->actor);
    $b = otraBoletaResumenFiscal($this);
    $component = Livewire::test(ResumenesDiarios::class)->set('formulario', true)
        ->assertSee('wire:model.live="marcarTodas"', false)
        ->assertSet('marcarTodas', false);

    $component->set('marcarTodas', true)
        ->assertSet('seleccion', [(string) $a->id, (string) $b->id])
        ->call('revisarGeneracion')->assertHasNoErrors();

    $component->set('marcarTodas', false)->assertSet('seleccion', []);
    $component->set('marcarTodas', true)->assertSet('seleccion', [(string) $a->id, (string) $b->id]);
    $component->set('fechaBoletas', now('America/Lima')->subDay()->toDateString())
        ->assertSet('marcarTodas', false)->assertSet('seleccion', []);
});

test('summary reservations are enforced by a database uniqueness constraint and stale sends cannot be repeated', function () {
    $a = emitirFiscal($this->cobro, $this->actor);
    $service = app(GestionResumenes::class);
    $r = $service->generar($this->actor, [$a->id], (string) Str::uuid());
    expect(fn () => DB::transaction(fn () => $r->detalles()->create(['comprobante_id' => $a->id, 'comprobante_activo_id' => $a->id, 'linea' => 2, 'numero_fiscal' => IdentidadComprobante::numeroFiscal($a)])))->toThrow(QueryException::class);
    $r->update(['estado' => 'en_proceso', 'envio_iniciado_at' => now()->subMinutes(3)]);
    $service->recuperarInterrumpido($this->actor, $r->id);
    expect($r->fresh()->estado)->toBe('resultado_incierto');
    $service->enviar($this->actor, $r->id);
    Http::assertNothingSent();
});

test('new summary sequences and memberships remain independent across environments without a network call', function () {
    $a = emitirFiscal($this->cobro, $this->actor);
    $service = app(GestionResumenes::class);
    $beta = $service->generar($this->actor, [$a->id], (string) Str::uuid());
    // Isolated database fixture only; no application credentials/environment or remote endpoint is changed.
    $b = otraBoletaResumenFiscal($this);
    $b->update(['entorno' => 'produccion', 'configuracion_tributaria' => [...$b->configuracion_tributaria, 'entorno' => 'produccion']]);
    $testConfig = ConfiguracionFacturacion::firstOrFail();
    config(['services.facturacion.entorno' => 'produccion']);
    $testConfig->update(['entorno' => 'produccion']);
    $produccion = $service->generar($this->actor, [$b->id], (string) Str::uuid());
    expect($beta->entorno)->toBe('beta')->and($produccion->entorno)->toBe('produccion')->and($beta->correlativo)->toBe(1)->and($produccion->correlativo)->toBe(1)
        ->and($beta->nombre)->toBe($produccion->nombre);
    expect(fn () => $service->enviar($this->actor, $beta->id))->toThrow(ValidationException::class);
});

test('freezes individual boleta mode while historical and explicitly summarized documents retain their own route', function () {
    $config = ConfiguracionFacturacion::firstOrFail();
    $config->update(['modalidad_boletas_beta' => 'individual']);
    $c = emitirFiscal($this->cobro, $this->actor);
    expect(ModalidadBoletas::de($c))->toBe('individual');
    $config->update(['modalidad_boletas_beta' => 'resumen_diario']);
    expect(ModalidadBoletas::de($c->fresh()))->toBe('individual')
        ->and(app(GestionResumenes::class)->elegibles($this->actor)->whereKey($c->id)->exists())->toBeFalse();
    Http::fake(['https://facturacion.example.test/api/' => Http::response([[
        'estado' => '1', 'codigo_error' => '', 'nombre_xml' => IdentidadComprobante::nombre($c).'.XML',
        'hash_cpe' => 'hash-de-prueba', 'xml' => 'https://facturacion.example.test/xml', 'cdr' => 'https://facturacion.example.test/cdr',
    ]])]);
    app(EnviarComprobante::class)->enviar($this->actor, $c->id);
    app(EnviarComprobante::class)->enviar($this->actor, $c->id);
    expect($c->fresh()->estado_sunat->value)->toBe('aceptado')->and($c->envios()->count())->toBe(1)
        ->and($c->envios()->first()->ticket)->toBeNull()->and(ResumenDiario::count())->toBe(0)
        ->and($c->cobro->fresh()->estado->value)->toBe('confirmado');
});

test('production individual boletas require explicit confirmation and never inherit Beta choice', function () {
    $config = ConfiguracionFacturacion::firstOrFail();
    $config->update(['modalidad_boletas_beta' => 'individual', 'entorno' => 'produccion']);
    expect(ModalidadBoletas::configurada($config))->toBe('resumen_diario');
    $config->modalidad_boletas_produccion = 'individual';
    expect(fn () => ModalidadBoletas::configurada($config))->toThrow(ValidationException::class);
    $config->individual_produccion_confirmada = true;
    expect(ModalidadBoletas::configurada($config))->toBe('individual');
});

test('a queued individual send reuses durable attempt protection and keeps only IDs in its payload', function () {
    ConfiguracionFacturacion::firstOrFail()->update(['modalidad_boletas_beta' => 'individual']);
    Queue::fake();
    $c = emitirFiscal($this->cobro, $this->actor);
    Livewire::test(ComprobantePantalla::class, ['comprobante' => $c])->call('solicitarEnvioCola')->call('enviarEnCola')->assertHasNoErrors();
    Queue::assertPushedOn('sunat', EnviarComprobanteSunat::class, fn ($job) => $job->comprobanteId === $c->id && $job->usuarioId === $this->actor->id && $job->tries === 1);
    Http::fake(['https://facturacion.example.test/api/' => Http::response([[
        'estado' => '1', 'codigo_error' => '', 'nombre_xml' => IdentidadComprobante::nombre($c).'.XML',
        'hash_cpe' => 'hash-de-prueba', 'xml' => 'https://facturacion.example.test/xml', 'cdr' => 'https://facturacion.example.test/cdr',
    ]])]);
    Queue::assertPushed(EnviarComprobanteSunat::class, 1);
    $job = new EnviarComprobanteSunat($c->id, $this->actor->id);
    $job->handle(app(EnviarComprobante::class));
    $job->handle(app(EnviarComprobante::class));
    expect($c->envios()->count())->toBe(1)->and($c->fresh()->estado_sunat->value)->toBe('aceptado');
});

test('new individual fiscal emissions automatically enqueue exactly once without any network in the request', function (string $tipo) {
    Queue::fake();
    ConfiguracionFacturacion::firstOrFail()->update(['modalidad_boletas_beta' => 'individual']);
    $caja = MovimientoCaja::count();
    $stock = MovimientoInventario::count();
    $c = emitirFiscal($this->cobro, $this->actor, $tipo);
    emitirFiscal($this->cobro, $this->actor, $tipo);
    expect(app(ProgramarEnvioSunat::class)->encolar($this->actor, $c->id))->toBeFalse();
    Queue::assertPushedOn('sunat', EnviarComprobanteSunat::class, fn ($job) => $job->connection === 'sunat' && $job->comprobanteId === $c->id && $job->afterCommit === false);
    Queue::assertPushed(EnviarComprobanteSunat::class, 1);
    expect($c->fresh()->envio_encolado_at)->not->toBeNull()->and($c->fresh()->estado_sunat->value)->toBe('pendiente')
        ->and($c->envios()->count())->toBe(0)->and(MovimientoCaja::count())->toBe($caja)->and(MovimientoInventario::count())->toBe($stock)
        ->and($c->xml_ruta)->toBeNull();
})->with(['01', '03']);

test('summary boletas are not automatically queued or sent', function () {
    Queue::fake();
    $c = emitirFiscal($this->cobro, $this->actor);
    expect($c->envio_encolado_at)->toBeNull()->and($c->envios()->count())->toBe(0)
        ->and(app(GestionResumenes::class)->elegibles($this->actor)->whereKey($c->id)->exists())->toBeTrue();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});

test('database fiscal queue and its document roll back together despite sync default or after commit flags', function () {
    config(['queue.default' => 'sync', 'queue.connections.database.after_commit' => true]);
    $jobs = DB::table('jobs')->count();
    $ultimo = SerieComprobante::where('serie', 'F001')->first()->ultimo_correlativo;
    try {
        DB::transaction(function () use ($jobs) {
            $c = emitirFiscal($this->cobro, $this->actor, '01');
            expect(DB::table('jobs')->where('queue', 'sunat')->count())->toBe($jobs + 1)->and($c->envio_encolado_at)->not->toBeNull();
            throw new RuntimeException('force rollback of fixture');
        });
    } catch (RuntimeException $error) {
        expect($error->getMessage())->toBe('force rollback of fixture');
    }
    expect(Comprobante::count())->toBe(0)->and(DB::table('jobs')->count())->toBe($jobs)
        ->and(SerieComprobante::where('serie', 'F001')->first()->ultimo_correlativo)->toBe($ultimo)
        ->and($this->cobro->fresh()->estado->value)->toBe('confirmado');
});

test('a queue insertion failure cannot commit a number without its delivery task or duplicate an existing charge', function () {
    $cola = Mockery::mock();
    $cola->shouldReceive('push')->once()->andThrow(new RuntimeException('queue unavailable fixture'));
    Queue::shouldReceive('connection')->once()->with('sunat')->andReturn($cola);
    expect(fn () => emitirFiscal($this->cobro, $this->actor, '01'))->toThrow(RuntimeException::class);
    expect(Comprobante::count())->toBe(0)->and($this->cobro->fresh()->estado->value)->toBe('confirmado')
        ->and(SerieComprobante::where('serie', 'F001')->first()->ultimo_correlativo)->toBe(0);
});

test('queued automatic work still checks current permissions and cannot send after revocation', function () {
    Queue::fake();
    $c = emitirFiscal($this->cobro, $this->actor, '01');
    $this->actor->update(['activo' => false]);
    $job = new EnviarComprobanteSunat($c->id, $this->actor->id);
    try {
        $job->handle(app(EnviarComprobante::class));
        $this->fail('Inactive user must not send');
    } catch (FalloSunat $error) {
        $job->failed($error);
    }
    Http::assertNothingSent();
    expect($c->envios()->count())->toBe(0)->and($c->fresh()->envio_encolado_at)->toBeNull()
        ->and($c->cobro->fresh()->estado->value)->toBe('confirmado');
});

test('opening a historical pending invoice never schedules it automatically while new queued status refreshes safely', function () {
    Queue::fake();
    $c = emitirFiscal($this->cobro, $this->actor, '01');
    $component = Livewire::test(ComprobantePantalla::class, ['comprobante' => $c])->assertSee('En cola SUNAT')->assertSeeHtml('wire:poll.5s');
    $c->update(['envio_encolado_at' => null]); // Represents the nullable migration default of a historical document.
    $component->call('$refresh')->assertDontSee('En cola SUNAT');
    Queue::assertPushed(EnviarComprobanteSunat::class, 1); // Only the original emission scheduled work.
    $c->update(['envio_encolado_at' => now(), 'estado_sunat' => 'aceptado']);
    $component->call('$refresh')->assertDontSeeHtml('wire:poll.5s');
});

test('worker configuration preview is harmless and contains the dedicated fiscal queue', function () {
    if (PHP_OS_FAMILY !== 'Linux') {
        $this->markTestSkipped('systemd preview applies to Linux');
    }
    expect(Artisan::call('facturacion:worker'))->toBe(0);
    expect(Artisan::output())->toContain('queue:work sunat --queue=sunat', 'Restart=always', 'Vista previa');
});

test('the database worker consumes an automatic task verifies the CDR and does not requeue the paid document', function () {
    ConfiguracionFacturacion::firstOrFail()->update(['modalidad_boletas_beta' => 'individual']);
    $c = emitirFiscal($this->cobro, $this->actor);
    expect(DB::table('jobs')->where('queue', 'sunat')->count())->toBe(1);
    Http::fake(['https://facturacion.example.test/api/' => Http::response([[
        'estado' => '1', 'codigo_error' => '', 'nombre_xml' => IdentidadComprobante::nombre($c).'.XML',
        'hash_cpe' => 'hash-de-prueba', 'xml' => 'https://facturacion.example.test/xml', 'cdr' => 'https://facturacion.example.test/cdr',
    ]])]);
    $this->artisan('queue:work', ['connection' => 'sunat', '--queue' => 'sunat', '--once' => true, '--tries' => 1, '--memory' => 1024])->assertSuccessful();
    expect($c->fresh()->estado_sunat->value)->toBe('aceptado')->and($c->envios()->count())->toBe(1)
        ->and(DB::table('jobs')->where('queue', 'sunat')->count())->toBe(0)->and($c->cobro->fresh()->estado->value)->toBe('confirmado');
    emitirFiscal($this->cobro, $this->actor);
    expect(DB::table('jobs')->where('queue', 'sunat')->count())->toBe(0);
});

test('emite factura o boleta individual mediante la API sin certificado ni archivos fiscales locales', function (string $tipo, string $serie) {
    $url = 'https://facturacion.example.test/api/';
    config(['services.facturacion.url' => $url, 'services.facturacion.entorno' => 'beta']);
    ConfiguracionFacturacion::firstOrFail()->update(['modalidad_boletas_beta' => 'individual', 'certificado_ruta' => null]);
    Http::preventStrayRequests();
    $nombre = "20131312955-{$tipo}-{$serie}-1.XML";
    $xml = $url.'xml/'.$nombre;
    $cdr = $url.'cdr/R-'.$nombre;
    Http::fake([$url => Http::response([[
        'estado' => '1', 'codigo_error' => '', 'nombre_xml' => $nombre,
        'hash_cpe' => 'hash-prueba', 'xml' => $xml, 'cdr' => $cdr,
    ]])]);
    $receptor = fiscalCliente($tipo);
    if ($tipo === '03') {
        $receptor = array_replace($receptor, ['tipo' => '1', 'numero' => '60879865']);
    }
    $config = ConfiguracionFacturacion::firstOrFail();
    $afectaciones = $this->cobro->detalles()->pluck('id')->mapWithKeys(fn (int $id): array => [$id => '10'])->all();
    $c = app(EmitirComprobante::class)->emitir($this->actor, $this->cobro->id, (string) Str::uuid(), $receptor, $afectaciones, ConfigurarFacturacion::version(Empresa::firstOrFail(), $config));

    expect($c->xml_ruta)->toBeNull();
    Http::assertNothingSent();
    $enviador = app(EnviarComprobante::class);
    (new EnviarComprobanteSunat($c->id, $this->actor->id))->handle($enviador);
    $enviador->enviar($this->actor, $c->id);

    $c->refresh();
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $solicitud): bool => $solicitud['cabecera']['tipo_comprobante'] === $tipo
        && $solicitud['ose'] === 0
        && $solicitud['emisor']['ose'] === 0
        && $solicitud['cliente']['ruc'] === $receptor['numero']
        && $solicitud['cabecera']['total_a_pagar'] === $c->total
        && $solicitud['items'][0]['codigo'] === 'EJ-GASEOSA');
    expect($c->estado_sunat->value)->toBe('aceptado')
        ->and($c->hash_documento)->toBe('hash-prueba')
        ->and($c->cdr_ruta)->toBeNull()
        ->and(Storage::disk('local')->allFiles('comprobantes'))->toBe([]);
    $this->get(route('comprobantes.archivo', [$c, 'xml']))->assertRedirect($xml);
    $this->get(route('comprobantes.archivo', [$c, 'cdr']))->assertRedirect($cdr);
})->with(['factura' => ['01', 'F001'], 'boleta' => ['03', 'B001']]);

test('prepara RC con los datos de las boletas y CS con el ticket conservado', function () {
    $boleta = emitirFiscal($this->cobro, $this->actor);
    $resumen = app(GestionResumenes::class)->generar($this->actor, [$boleta->id], (string) Str::uuid());
    $config = ConfiguracionFacturacion::firstOrFail();
    $datos = app(DatosApiFacturacion::class);

    $rc = $datos->resumen($resumen, $config);
    expect($rc['ose'])->toBe(0)
        ->and($rc['cabecera']['tipo_comprobante'])->toBe('RC')
        ->and($rc['items'][0])->toMatchArray(['tipodoc' => '03', 'serie' => 'B001', 'condicion' => 1, 'importe_total' => $boleta->total])
        ->toHaveKeys(['tipodoc_ad', 'numdoc_ad']);
    expect(array_key_exists('tipdoc_ad', $rc['items'][0]))->toBeFalse();
    expect(fn () => $datos->consulta($resumen, $config))->toThrow(ValidationException::class);
    $resumen->update(['ticket' => '1234567890123']);
    expect($datos->consulta($resumen->fresh(), $config)['cabecera'])
        ->toBe(['tipo_comprobante' => 'CS', 'ticket' => '1234567890123', 'nombre_xml' => $resumen->nombre]);
});

test('registra por API el ticket del RC y acepta las boletas únicamente tras una consulta CS definitiva', function () {
    $url = 'https://facturacion.example.test/api/';
    config(['services.facturacion.url' => $url, 'services.facturacion.entorno' => 'beta']);
    ConfiguracionFacturacion::firstOrFail()->update(['certificado_ruta' => null]);
    Http::preventStrayRequests();
    $boleta = emitirFiscal($this->cobro, $this->actor);
    $gestion = app(GestionResumenes::class);
    $resumen = $gestion->generar($this->actor, [$boleta->id], (string) Str::uuid());
    $nombre = $resumen->nombre;
    $ticket = '1796408480225';
    $cdr = $url.'cdr/20131312955/R-'.$nombre.'.XML';
    Http::fake([$url => Http::sequence()
        ->push([['ticket' => $ticket, 'nombre_xml' => $nombre, 'estado' => 1, 'cod_error' => '', 'mensaje_error' => '']])
        ->push([['estado' => 2]])
        ->push([['estado' => 1, 'codigo_sunat' => '0', 'nombre_xml' => $nombre.'.XML', 'xml' => $url.'xml/20131312955'.$nombre.'.XML', 'cdr' => $cdr]])]);

    $gestion->enviar($this->actor, $resumen->id);
    $gestion->enviar($this->actor, $resumen->id);
    $pendiente = $gestion->consultar($this->actor, $resumen->id);
    expect($pendiente->estado)->toBe('enviado')
        ->and($pendiente->ticket)->toBe($ticket)
        ->and($boleta->fresh()->estado_sunat->value)->toBe('enviado');

    $aceptado = $gestion->consultar($this->actor, $resumen->id);
    $gestion->consultar($this->actor, $resumen->id);
    expect($aceptado->estado)->toBe('aceptado')
        ->and($aceptado->ticket)->toBe($ticket)
        ->and($aceptado->xml_url)->toBeNull()
        ->and($aceptado->xml_ruta)->toBeNull()
        ->and($aceptado->cdr_ruta)->toBeNull()
        ->and($boleta->fresh()->estado_sunat->value)->toBe('aceptado')
        ->and(Storage::disk('local')->allFiles('resumenes'))->toBe([])
        ->and(Storage::disk('local')->allFiles('comprobantes'))->toBe([]);
    Http::assertSentCount(3);
    expect(Http::recorded()->map(fn (array $intercambio): string => $intercambio[0]['cabecera']['tipo_comprobante'])->all())->toBe(['RC', 'CS', 'CS']);
    Http::assertSent(fn (Request $solicitud): bool => $solicitud['cabecera']['tipo_comprobante'] === 'CS'
        && $solicitud['cabecera']['ticket'] === $ticket && $solicitud['cabecera']['nombre_xml'] === $nombre);
    $this->get(route('resumenes.archivo', [$resumen, 'cdr']))->assertRedirect($cdr);
    $this->get(route('resumenes.archivo', [$resumen, 'xml']))->assertNotFound();
});

test('recovers interrupted durable attempts without repeating a potentially completed send', function () {
    $c = emitirFiscal($this->cobro, $this->actor, '01');
    $envio = $c->envios()->create(['intento' => 1, 'estado' => 'en_proceso', 'iniciado_at' => now()->subMinutes(3)]);
    Livewire::test(ComprobantePantalla::class, ['comprobante' => $c])->assertSee('Desconocido');
    app(EnviarComprobante::class)->enviar($this->actor, $c->id);
    Http::assertNothingSent();
    expect($envio->fresh()->estado->value)->toBe('resultado_incierto');
});

test('failed jobs may release only a queue reservation before any fiscal send attempt exists', function (bool $intento) {
    Queue::fake();
    $c = emitirFiscal($this->cobro, $this->actor, '01');
    $job = new EnviarComprobanteSunat($c->id, $this->actor->id);
    if ($intento) {
        Http::fake(['https://facturacion.example.test/api/' => Http::failedConnection()]);
        $job->handle(app(EnviarComprobante::class));
    }
    $job->failed(new RuntimeException('SECRET-RAW-HTTP'));
    if ($intento) {
        expect($c->fresh()->envio_encolado_at)->not->toBeNull()->and($c->fresh()->estado_sunat->value)->toBe('desconocido')
            ->and($c->fresh()->envio_cola_error)->toBeNull();
        expect(app(ProgramarEnvioSunat::class)->encolar($this->actor, $c->id))->toBeFalse();
    } else {
        expect($c->fresh()->envio_encolado_at)->toBeNull()->and($c->fresh()->envio_cola_error)->not->toContain('SECRET')
            ->and($c->fresh()->estado_sunat->value)->toBe('pendiente');
        expect(app(ProgramarEnvioSunat::class)->encolar($this->actor, $c->id))->toBeTrue();
    }
})->with([false, true]);

test('un RC sin ticket verificable queda incierto y no repite la solicitud a la API', function () {
    $url = 'https://facturacion.example.test/api/';
    $boleta = emitirFiscal($this->cobro, $this->actor);
    $gestion = app(GestionResumenes::class);
    $resumen = $gestion->generar($this->actor, [$boleta->id], (string) Str::uuid());
    Http::fake([$url => Http::response([[
        'ticket' => '', 'estado' => 2, 'cod_error' => 'soap-env:Client.0151',
        'nombre_xml' => $resumen->nombre, 'mensaje_error' => 'ticket: 1796406905659',
    ]])]);

    $gestion->enviar($this->actor, $resumen->id);
    $gestion->enviar($this->actor, $resumen->id);

    expect($resumen->fresh()->estado)->toBe('resultado_incierto')
        ->and($resumen->fresh()->ticket)->toBeNull()
        ->and($boleta->fresh()->estado_sunat->value)->toBe('pendiente')
        ->and($gestion->elegibles($this->actor)->whereKey($boleta->id)->exists())->toBeFalse();
    Http::assertSentCount(1);
});
