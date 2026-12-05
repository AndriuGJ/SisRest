<?php

namespace App\Services\Facturacion;

use App\Enums\EstadoComprobanteEnvio as EnvioEstado;
use App\Models\Comprobante;
use App\Models\ComprobanteEnvio;
use App\Models\ConfiguracionFacturacion;
use App\Models\Empresa;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

class EnviarComprobante
{
    public function enviar(User $actor, int $id): Comprobante
    {
        $salida = DB::transaction(function () use ($actor, $id): ?ComprobanteEnvio {
            $e = Empresa::where('singleton', 1)->lockForUpdate()->firstOrFail();
            $config = ConfiguracionFacturacion::where('empresa_id', $e->id)->lockForUpdate()->firstOrFail();
            $c = Comprobante::lockForUpdate()->findOrFail($id);
            AccesoFacturacion::cobro($actor, $c->cobro()->firstOrFail(), 'comprobantes.emitir');
            $this->validarConfiguracion($e, $config, $c);
            ReglasFiscales::exigir(IdentidadComprobante::dato($c, 'tipo') !== '03' || ModalidadBoletas::resumen($c) || $config->entorno->value !== 'produccion' || $config->individual_produccion_confirmada, 'No está confirmada la autorización para boletas individuales en producción.');
            if (IdentidadComprobante::dato($c, 'tipo') === '03' && $c->resumenActivo()->exists()) {
                return null; // A grouped or historical RC already owns this boleta.
            }
            if ($c->envios()->exists()) {
                // Never send again when a previous request might have reached SUNAT.
                return null;
            }
            $hoy = CarbonImmutable::now('America/Lima');
            $tipo = IdentidadComprobante::dato($c, 'tipo');
            ReglasFiscales::exigir($c->fecha_emision->toDateString() <= $hoy->toDateString() && $c->fecha_emision->addDays($tipo === '03' ? 7 : 3)->toDateString() >= $hoy->toDateString(), 'El comprobante está fuera del plazo de envío. Revisa su regularización tributaria.');
            ReglasFiscales::exigir(IdentidadComprobante::dato($c, 'proveedor') === 'api', 'Este comprobante se generó con el flujo anterior. Concilia su estado antes de volver a emitir.');
            ReglasFiscales::exigir(! ModalidadBoletas::resumen($c), 'Esta boleta se envía desde Resúmenes diarios.');
            ReglasFiscales::exigir(ApiFacturacion::habilitadaPara($c->entorno), 'Configura la API para el entorno de este comprobante.');

            return $c->envios()->create(['intento' => 1, 'usuario_id' => $actor->id, 'estado' => 'en_proceso', 'iniciado_at' => now()]);
        }, 3);
        $c = Comprobante::findOrFail($id);
        if ($salida !== null) {
            $this->enviarPorApi($actor, $c, $salida);
        }

        return $c->refresh();
    }

    private function enviarPorApi(User $actor, Comprobante $c, ComprobanteEnvio $envio): void
    {
        try {
            $config = ConfiguracionFacturacion::firstOrFail();
            $empresa = Empresa::where('singleton', 1)->firstOrFail();
            $this->validarConfiguracion($empresa, $config, $c);
            $respuesta = app(ApiFacturacion::class)->enviar(app(DatosApiFacturacion::class)->venta($c, $config));
            $prefijo = $c->emisor['ruc'].'-'.IdentidadComprobante::dato($c, 'tipo').'-'.IdentidadComprobante::dato($c, 'serie').'-';
            $nombres = [$prefijo.$c->correlativo, IdentidadComprobante::nombre($c)];
            $nombre = preg_replace('/\.xml$/i', '', $respuesta['nombre_xml'] ?? '');
            ReglasFiscales::exigir(in_array($nombre, $nombres, true) && $respuesta['estado'] === '1'
                && $respuesta['codigo_error'] === null && filled($respuesta['xml']) && filled($respuesta['cdr']) && filled($respuesta['hash_cpe']), 'La API no confirmó la aceptación de este comprobante.');

            DB::transaction(function () use ($actor, $c, $envio, $respuesta): void {
                $actual = Comprobante::lockForUpdate()->findOrFail($c->id);
                $actual->update([
                    'estado_sunat' => 'aceptado',
                    'hash_documento' => $respuesta['hash_cpe'],
                    'configuracion_tributaria' => [...$actual->configuracion_tributaria, 'xml_url' => $respuesta['xml'], 'cdr_url' => $respuesta['cdr']],
                ]);
                $envio->update(['estado' => 'aceptado', 'xml_nombre' => $respuesta['nombre_xml'], 'mensaje' => $respuesta['mensaje_sunat'], 'finalizado_at' => now()]);
                activity()->causedBy($actor)->performedOn($actual)->log('Aceptación confirmada por API de facturación');
            }, 3);
        } catch (Throwable) {
            DB::transaction(function () use ($c, $envio): void {
                $actual = Comprobante::lockForUpdate()->findOrFail($c->id);
                $envio->update(['estado' => 'resultado_incierto', 'mensaje' => 'La API no devolvió una aceptación verificable. Concilia el resultado antes de emitir otro documento.', 'finalizado_at' => now()]);
                $actual->update(['estado_sunat' => 'desconocido']);
            }, 3);
        }
    }

    public function recuperarInterrumpido(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $c = Comprobante::lockForUpdate()->findOrFail($id);
            AccesoFacturacion::cobro($actor, $c->cobro()->firstOrFail());
            $envio = $c->envios()->lockForUpdate()->orderByDesc('id')->first();
            if (! $envio) {
                return;
            }
            $inicio = $envio->estado === EnvioEstado::EN_PROCESO ? $envio->iniciado_at : ($envio->consulta_iniciada_at ?? $envio->iniciado_at);
            if (! $inicio?->lte(now()->subMinutes(2))) {
                return;
            }
            if ($envio->estado === EnvioEstado::EN_PROCESO) {
                $envio->update(['estado' => 'resultado_incierto', 'consultando' => false, 'finalizado_at' => now(), 'mensaje' => 'El envío se interrumpió sin respuesta verificable. Consulta o concilia el resultado antes de repetirlo.']);
                $c->update(['estado_sunat' => 'desconocido']);
            } elseif ($envio->consultando) {
                $envio->update(['consultando' => false, 'consulta_finalizada_at' => now()]);
            }
        }, 3);
    }

    private function validarConfiguracion(Empresa $e, ConfiguracionFacturacion $config, Comprobante $c): void
    {
        ReglasFiscales::exigir($config->habilitada && $config->entorno->value === IdentidadComprobante::dato($c, 'entorno') && $e->ruc === ($c->emisor['ruc'] ?? null) && $config->usuario_sol !== null && $config->clave_sol !== null, 'El emisor o entorno actual no corresponde al comprobante, o la facturación está deshabilitada.');
    }
}
