<?php

namespace App\Services\Facturacion;

use App\Models\Comprobante;
use App\Models\ConfiguracionFacturacion;
use App\Models\Empresa;
use App\Models\ResumenDiario;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class GestionResumenes
{
    /** @return Builder<Comprobante> */
    public function elegibles(User $actor): Builder
    {
        return AccesoResumenes::comprobantes($actor)->where('configuracion_tributaria->tipo', '03')->where('configuracion_tributaria->proveedor', 'api')->where('estado', 'emitido')->where('estado_sunat', 'pendiente')
            ->where(fn ($q) => $q->whereNull('configuracion_tributaria->modalidad_envio')->orWhere('configuracion_tributaria->modalidad_envio', 'resumen_diario'))
            ->where('moneda', 'PEN')->whereDoesntHave('envios')->whereDoesntHave('resumenActivo');
    }

    /** @param list<int|string> $ids */
    public function generar(User $actor, array $ids, string $clave): ResumenDiario
    {
        Validator::make(compact('ids', 'clave'), ['clave' => 'required|uuid', 'ids' => 'required|array|min:1|max:500', 'ids.*' => 'required|integer|min:1|distinct'])->validate();
        $ids = array_map(intval(...), $ids);
        sort($ids);

        return DB::transaction(function () use ($actor, $ids, $clave): ResumenDiario {
            $empresa = Empresa::where('singleton', 1)->lockForUpdate()->firstOrFail();
            AccesoFacturacion::usuario($actor, 'comprobantes.emitir');
            if ($previo = ResumenDiario::where('clave_idempotencia', $clave)->first()) {
                AccesoResumenes::autorizar($actor, $previo, 'comprobantes.emitir');
                $anteriores = $previo->detalles()->orderBy('comprobante_id')->pluck('comprobante_id')->all();
                ReglasFiscales::exigir($previo->usuario_id === $actor->id && $anteriores === $ids, 'La solicitud ya corresponde a otra selección de boletas.');

                return $previo;
            }
            $config = ConfiguracionFacturacion::where('empresa_id', $empresa->id)->lockForUpdate()->firstOrFail();
            $boletas = Comprobante::with('detalles')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            ReglasFiscales::exigir($boletas->count() === count($ids), 'Una boleta seleccionada ya no existe.');
            $primera = $boletas->firstOrFail();
            $hoy = CarbonImmutable::now('America/Lima');
            EmitirComprobante::configurada($empresa, $config, $hoy);
            $this->plazo($primera->fecha_emision);
            ReglasFiscales::exigir($this->elegibles($actor)->whereIn('id', $ids)->count() === count($ids), 'Una boleta ya fue vinculada, enviada, no es elegible o no tienes acceso a ella.');
            $total = '0.00';
            foreach ($boletas as $c) {
                ReglasFiscales::exigir($c->entorno === $config->entorno->value && IdentidadComprobante::dato($c, 'entorno') === $c->entorno && $c->fecha_emision->toDateString() === $primera->fecha_emision->toDateString() && ($c->emisor['ruc'] ?? null) === $empresa->ruc && $c->moneda === $primera->moneda, 'Agrupa boletas de la misma fecha, emisor, moneda y entorno configurado.');
                ReglasFiscales::exigir(IdentidadComprobante::dato($c, 'proveedor') === 'api', 'El resumen por API requiere boletas del nuevo flujo.');
                $total = bcadd($total, $c->total, 2);
            }
            $entorno = $config->entorno->value;
            $fecha = $hoy->toDateString();
            $fila = DB::table('secuencias_resumen')->where(compact('entorno', 'fecha'))->lockForUpdate()->first();
            $max = (int) ResumenDiario::where('entorno', $entorno)->whereDate('fecha_generacion', $fecha)->max('correlativo');
            $numero = max($max, (int) ($fila->correlativo ?? 0)) + 1;
            ReglasFiscales::exigir($numero <= 99999, 'Se agotó la secuencia de resúmenes del día.');
            $nombre = $empresa->ruc.'-RC-'.$hoy->format('Ymd').'-'.$numero;
            $r = ResumenDiario::create(['empresa_id' => $empresa->id, 'usuario_id' => $actor->id, 'clave_idempotencia' => $clave, 'entorno' => $entorno, 'nombre' => $nombre, 'correlativo' => $numero, 'fecha_emision' => $primera->fecha_emision, 'fecha_generacion' => $hoy, 'moneda' => $primera->moneda, 'total' => $total, 'emisor' => $primera->emisor, 'estado' => 'pendiente', 'proveedor' => 'api']);
            foreach ($boletas as $i => $c) {
                $r->detalles()->create(['comprobante_id' => $c->id, 'comprobante_activo_id' => $c->id, 'linea' => $i + 1, 'numero_fiscal' => IdentidadComprobante::numeroFiscal($c)]);
            }
            DB::table('secuencias_resumen')->updateOrInsert(compact('entorno', 'fecha'), ['correlativo' => $numero]);
            $this->evento($actor, $r, 'generacion', 'Resumen reservado para envío por API.');

            return $r;
        }, 3);
    }

    public function enviar(User $actor, int $id): ResumenDiario
    {
        $salida = DB::transaction(function () use ($actor, $id): ?array {
            $empresa = Empresa::where('singleton', 1)->lockForUpdate()->firstOrFail();
            $config = ConfiguracionFacturacion::where('empresa_id', $empresa->id)->lockForUpdate()->firstOrFail();
            $r = ResumenDiario::lockForUpdate()->findOrFail($id);
            AccesoResumenes::autorizar($actor, $r, 'comprobantes.emitir');
            if ($r->envio_historico_id !== null || $r->envio_iniciado_at !== null) {
                return null; // Never repeat any send, including an uncertain or rejected one.
            }
            $this->configuracion($empresa, $config, $r);
            $this->plazo($r->fecha_emision);
            ReglasFiscales::exigir($r->estado === 'pendiente', 'El resumen no está pendiente de envío.');
            $r->update(['estado' => 'en_proceso', 'envio_iniciado_at' => now()]);
            $this->evento($actor, $r, 'envio_iniciado', 'Solicitud de envío reservada; no se permite repetirla.');

            return [$r, $config];
        }, 3);
        if ($salida) {
            [$r, $config] = $salida;
            try {
                $ticket = app(ApiFacturacion::class)->ticketResumen(app(DatosApiFacturacion::class)->resumen($r, $config), $r->nombre);
                DB::transaction(function () use ($actor, $id, $ticket): void {
                    $r = ResumenDiario::lockForUpdate()->findOrFail($id);
                    if ($r->ticket !== null || $this->terminal($r)) {
                        return;
                    }
                    $r->update(['estado' => 'enviado', 'ticket' => $ticket, 'envio_finalizado_at' => now(), 'mensaje' => 'SUNAT devolvió un ticket; pendiente de CDR verificable.']);
                    $this->boletas($r)->each(fn ($c) => $c->update(['estado_sunat' => 'enviado']));
                    $this->evento($actor, $r, 'ticket_recibido', 'Ticket conservado en el resumen. No constituye aceptación.');
                }, 3);
            } catch (Throwable $error) {
                $this->fallo($actor, $id, $error, false);
            }
        }

        return ResumenDiario::findOrFail($id);
    }

    public function consultar(User $actor, int $id): ResumenDiario
    {
        $salida = DB::transaction(function () use ($actor, $id): ?array {
            $empresa = Empresa::where('singleton', 1)->lockForUpdate()->firstOrFail();
            $config = ConfiguracionFacturacion::where('empresa_id', $empresa->id)->lockForUpdate()->firstOrFail();
            $r = ResumenDiario::lockForUpdate()->findOrFail($id);
            AccesoResumenes::autorizar($actor, $r);
            if ($this->terminal($r) || ($r->consultando && $r->consulta_iniciada_at?->gt(now()->subMinutes(2)))) {
                return null;
            }
            $this->configuracion($empresa, $config, $r);
            ReglasFiscales::exigir($r->ticket !== null && $r->ticket !== '', 'No hay ticket verificable. Concilia el envío; no lo repitas.');
            $r->update(['consultando' => true, 'consulta_iniciada_at' => now(), 'consulta_finalizada_at' => null]);

            return [$r, $config];
        }, 3);
        if ($salida) {
            [$r, $config] = $salida;
            try {
                $this->consultarPorApi($actor, $r, $config);
            } catch (Throwable $error) {
                $this->fallo($actor, $id, $error, true);
            }
        }

        return ResumenDiario::findOrFail($id);
    }

    private function consultarPorApi(User $actor, ResumenDiario $r, ConfiguracionFacturacion $config): void
    {
        $resultado = app(ApiFacturacion::class)->cdrResumen(app(DatosApiFacturacion::class)->consulta($r, $config), $r->nombre);
        DB::transaction(function () use ($actor, $r, $resultado): void {
            $r = ResumenDiario::lockForUpdate()->findOrFail($r->id);
            if ($this->terminal($r)) {
                return;
            }
            $r->update(['consultando' => false, 'consulta_finalizada_at' => now()]);
            if ($resultado === null) {
                $this->evento($actor, $r, 'consulta_pendiente', 'La API aún no devolvió un CDR verificable. Se conserva el ticket.');

                return;
            }
            $r->update(['estado' => 'aceptado', 'codigo_respuesta' => '0', 'mensaje' => $resultado['mensaje'], 'xml_url' => $resultado['xml'], 'cdr_url' => $resultado['cdr']]);
            $this->boletas($r)->each(fn (Comprobante $c) => $c->update(['estado_sunat' => 'aceptado']));
            $this->evento($actor, $r, 'cdr_verificado', $resultado['mensaje'], null, '0');
        }, 3);
    }

    public function recuperarInterrumpido(User $actor, int $id): void
    {
        DB::transaction(function () use ($actor, $id): void {
            $r = ResumenDiario::lockForUpdate()->findOrFail($id);
            AccesoResumenes::autorizar($actor, $r);
            if ($r->envio_historico_id !== null) {
                return;
            }
            if ($r->estado === 'en_proceso' && $r->ticket === null && $r->envio_iniciado_at?->lte(now()->subMinutes(2))) {
                $r->update(['estado' => 'resultado_incierto', 'envio_finalizado_at' => now()]);
                $this->evento($actor, $r, 'envio_interrumpido', 'Proceso interrumpido sin respuesta verificable. Concilia el resultado; no se permite reenviar.');
            } elseif ($r->consultando && $r->consulta_iniciada_at?->lte(now()->subMinutes(2))) {
                $r->update(['consultando' => false, 'consulta_finalizada_at' => now()]);
                $this->evento($actor, $r, 'consulta_interrumpida', 'Se conserva el ticket y el estado anterior; puede solicitarse otra consulta.');
            }
        }, 3);
    }

    /** @return Collection<int,Comprobante> */
    private function boletas(ResumenDiario $r): Collection
    {
        return Comprobante::whereIn('id', $r->detalles()->select('comprobante_id'))->orderBy('id')->lockForUpdate()->get();
    }

    private function configuracion(Empresa $e, ConfiguracionFacturacion $config, ResumenDiario $r): void
    {
        ReglasFiscales::exigir($r->proveedor === 'api', 'Este resumen se generó con el flujo anterior. Revisa su evidencia fiscal antes de regularizarlo.');
        ReglasFiscales::exigir(ApiFacturacion::habilitadaPara($r->entorno), 'Configura la API para el entorno del resumen.');
        ReglasFiscales::exigir($config->habilitada && $config->entorno->value === $r->entorno && $config->empresa_id === $r->empresa_id && $e->ruc === ($r->emisor['ruc'] ?? null) && $config->usuario_sol !== null && $config->clave_sol !== null, 'El emisor, entorno o credenciales actuales no corresponden al resumen.');
    }

    private function plazo(CarbonImmutable $fecha): void
    {
        $hoy = CarbonImmutable::now('America/Lima')->startOfDay();
        ReglasFiscales::exigir($fecha->startOfDay()->lte($hoy) && $fecha->addDays(7)->startOfDay()->gte($hoy), 'La fecha de emisión está fuera del plazo de siete días para informar el resumen.');
    }

    private function terminal(ResumenDiario $r): bool
    {
        return in_array($r->estado, ['aceptado', 'observado', 'rechazado'], true);
    }

    /** @param array<string,mixed>|null $diagnostico */
    private function evento(User $actor, ResumenDiario $r, string $operacion, string $mensaje, ?array $diagnostico = null, ?string $codigo = null): void
    {
        $r->eventos()->create(['usuario_id' => $actor->id, 'operacion' => $operacion, 'estado' => $r->estado, 'codigo' => $codigo, 'mensaje' => $mensaje, 'diagnostico' => $diagnostico, 'created_at' => now()]);
        activity()->causedBy($actor)->performedOn($r)->withProperties(['operacion' => $operacion, 'estado' => $r->estado, 'codigo' => $codigo])->log('Operación de resumen diario');
    }

    private function fallo(User $actor, int $id, #[\SensitiveParameter] Throwable $error, bool $consulta): void
    {
        $d = FalloSunat::desde($error)->seguro() + ['referencia' => (string) Str::uuid(), 'etapa' => 'api', 'operacion_api' => $consulta ? 'CS' : 'RC'];
        DB::transaction(function () use ($actor, $id, $consulta, $d): void {
            $r = ResumenDiario::lockForUpdate()->findOrFail($id);
            if ($this->terminal($r) || (! $consulta && $r->ticket !== null)) {
                return;
            }
            $r->update(['diagnostico' => $d, 'consultando' => false, ($consulta ? 'consulta_finalizada_at' : 'envio_finalizado_at') => now(), 'estado' => $consulta ? $r->estado : 'resultado_incierto']);
            $this->evento($actor, $r, $consulta ? 'consulta_sin_respuesta' : 'envio_incierto', $d['mensaje'], $d);
            Log::warning('Diagnóstico seguro de resumen SUNAT', $d + ['resumen_id' => $r->id, 'entorno' => $r->entorno]);
        }, 3);
    }
}
