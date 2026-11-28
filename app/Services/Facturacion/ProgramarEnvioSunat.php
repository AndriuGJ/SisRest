<?php

namespace App\Services\Facturacion;

use App\Jobs\EnviarComprobanteSunat;
use App\Models\Comprobante;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class ProgramarEnvioSunat
{
    public function encolar(User $actor, int $id): bool
    {
        return DB::transaction(function () use ($actor, $id): bool {
            $c = Comprobante::lockForUpdate()->findOrFail($id);
            AccesoFacturacion::cobro($actor, $c->cobro()->firstOrFail(), 'comprobantes.emitir');
            if (ModalidadBoletas::resumen($c) || $c->estado->value !== 'emitido' || $c->estado_sunat->value !== 'pendiente' || $c->envio_encolado_at !== null || $c->envios()->exists() || $c->resumenActivo()->exists()) {
                return false;
            }
            // Database-only connection on the SAME DB as the document. Only the queue row
            // is inserted here; another worker cannot see it until the outer commit.
            // Rolling back emission also rolls back the job, without an after-commit gap.
            $job = (new EnviarComprobanteSunat($c->id, $actor->id))->onConnection('sunat')->onQueue('sunat')->beforeCommit();
            Queue::connection('sunat')->push($job, '', 'sunat');
            $c->update(['envio_encolado_at' => now(), 'envio_cola_error' => null]);
            activity()->causedBy($actor)->performedOn($c)->withProperties(['operacion' => 'envio_encolado', 'entorno' => $c->entorno])->log('Comprobante programado para envío SUNAT');

            return true;
        }, 3);
    }
}
