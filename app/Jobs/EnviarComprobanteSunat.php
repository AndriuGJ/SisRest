<?php

namespace App\Jobs;

use App\Models\Comprobante;
use App\Models\User;
use App\Services\Facturacion\EnviarComprobante;
use App\Services\Facturacion\FalloSunat;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Only IDs enter the queue. The service's durable reservation prevents a repeated send. */
class EnviarComprobanteSunat implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public bool $failOnTimeout = true;

    public function __construct(public int $comprobanteId, public int $usuarioId) {}

    public function failed(#[\SensitiveParameter] ?Throwable $error): void
    {
        DB::transaction(function (): void {
            $c = Comprobante::lockForUpdate()->find($this->comprobanteId);
            if (! $c || $c->envios()->exists() || $c->resumenActivo()->exists() || $c->estado_sunat->value !== 'pendiente') {
                return; // An attempt may already have reached SUNAT. Never unlock it for retry.
            }
            $c->update(['envio_encolado_at' => null, 'envio_cola_error' => 'No se inició el envío. Revisa la configuración fiscal y los permisos del usuario antes de volver a encolar.']);
            activity()->performedOn($c)->withProperties(['operacion' => 'cola_fallida_sin_intento'])->log('No se inició el envío SUNAT desde la cola');
        }, 3);
    }

    public function handle(EnviarComprobante $servicio): void
    {
        try {
            $servicio->enviar(User::findOrFail($this->usuarioId), $this->comprobanteId);
        } catch (Throwable $error) {
            // The queue's failed_jobs must never serialize a raw SOAP error or credentials.
            throw FalloSunat::desde($error);
        }
    }
}
