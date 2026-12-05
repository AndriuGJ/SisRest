<?php

namespace App\Http\Controllers\Impresion;

use App\Enums\TipoTrabajoImpresion;
use App\Models\Comprobante;
use App\Models\TrabajoImpresion;
use App\Models\User;
use App\Services\Configuracion\IdentidadVisual;
use App\Services\Facturacion\RepresentacionFiscal;
use App\Services\Impresion\AccesoImpresion;
use App\Services\Impresion\ImpresionOperativa;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class TicketNavegadorController
{
    public function __invoke(TrabajoImpresion $trabajo, ImpresionOperativa $impresion): Response
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        abort_unless(in_array($trabajo->tipo, [TipoTrabajoImpresion::TICKET, TipoTrabajoImpresion::COMPROBANTE], true), 404);
        AccesoImpresion::trabajo($actor, $trabajo);

        $qr = $trabajo->tipo === TipoTrabajoImpresion::COMPROBANTE
            ? app(RepresentacionFiscal::class)->qrImagen(Comprobante::findOrFail($trabajo->documento_id))
            : null;

        return response()->view('facturacion.ticket-navegador', [
            'texto' => $impresion->texto($trabajo),
            'ancho' => ($trabajo->configuracion['ancho_mm'] ?? null) === 58 ? 58 : 80,
            'logo' => app(IdentidadVisual::class)->logoDatos($trabajo->contenido['logo'] ?? null),
            'qr' => $qr,
        ])->header('Cache-Control', 'private, no-store')->header('X-Frame-Options', 'SAMEORIGIN');
    }
}
