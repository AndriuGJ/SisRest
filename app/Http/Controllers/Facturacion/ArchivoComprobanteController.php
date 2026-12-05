<?php

namespace App\Http\Controllers\Facturacion;

use App\Enums\TipoTrabajoImpresion;
use App\Models\Comprobante;
use App\Models\TrabajoImpresion;
use App\Models\User;
use App\Services\Configuracion\IdentidadVisual;
use App\Services\Facturacion\AccesoFacturacion;
use App\Services\Facturacion\IdentidadComprobante;
use App\Services\Facturacion\RepresentacionFiscal;
use App\Services\Impresion\ImpresionOperativa;
use App\Services\Impresion\TicketOperativo;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class ArchivoComprobanteController
{
    public function __invoke(Comprobante $comprobante, string $archivo): Response
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        AccesoFacturacion::cobro($actor, $comprobante->cobro()->firstOrFail());
        if (in_array($archivo, ['pdf', 'pdf-80mm'], true)) {
            File::ensureDirectoryExists((string) config('dompdf.options.font_cache', storage_path('fonts')));
            $representacion = app(RepresentacionFiscal::class);

            if ($archivo === 'pdf-80mm') {
                return $this->pdfTicket($comprobante, $representacion);
            }

            return Pdf::loadView('facturacion.comprobante', [
                'c' => $comprobante->load('detalles'),
                'contenido' => $representacion->contenido($comprobante),
                'qr' => $representacion->qrImagen($comprobante),
            ])->setOption('isRemoteEnabled', false)
                ->setPaper('a4')->stream(IdentidadComprobante::nombre($comprobante).'.pdf')
                ->header('Cache-Control', 'private, no-store');
        }
        if (in_array($archivo, ['xml', 'cdr'], true) && IdentidadComprobante::dato($comprobante, 'proveedor') === 'api') {
            $url = IdentidadComprobante::dato($comprobante, $archivo.'_url');
            abort_unless(filter_var($url, FILTER_VALIDATE_URL) && parse_url($url, PHP_URL_SCHEME) === 'https', 404);

            return redirect()->away($url, 302, ['Cache-Control' => 'private, no-store']);
        }
        $ruta = match ($archivo) {
            'xml' => $comprobante->xml_ruta, 'cdr' => $comprobante->cdr_ruta, 'resumen' => $comprobante->envios()->latest('id')->first()?->xml_ruta, default => abort(404)
        };
        abort_unless($ruta !== null && Storage::disk('local')->exists($ruta), 404);

        return Storage::disk('local')->download($ruta, basename($ruta), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function pdfTicket(Comprobante $comprobante, RepresentacionFiscal $representacion): Response
    {
        $trabajo = TrabajoImpresion::where('documento_type', Comprobante::class)
            ->where('documento_id', $comprobante->id)
            ->where('tipo', TipoTrabajoImpresion::COMPROBANTE->value)
            ->whereNull('reimpresion_de_id')
            ->whereNotNull('configuracion')
            ->where('contenido->version', 1)
            ->oldest('id')
            ->first();

        if ($trabajo) {
            $texto = app(ImpresionOperativa::class)->texto($trabajo);
            $rutaLogo = $trabajo->contenido['logo'] ?? null;
        } else {
            $contenido = $representacion->contenido($comprobante);
            $texto = app(TicketOperativo::class)->texto($contenido, 80);
            $rutaLogo = $contenido['logo'] ?? null;
        }

        $logo = app(IdentidadVisual::class)->logoDatos($rutaLogo);
        $alto = (substr_count($texto, "\n") + 1) * 10 + ($logo ? 54 : 0) + 110;

        return Pdf::loadView('facturacion.ticket-navegador', [
            'texto' => $texto,
            'ancho' => 80,
            'logo' => $logo,
            'qr' => $representacion->qrImagen($comprobante),
            'esPdf' => true,
        ])->setOption('isRemoteEnabled', false)
            ->setPaper([0, 0, 80 * 72 / 25.4, $alto])
            ->download(IdentidadComprobante::nombre($comprobante).'-80mm.pdf')
            ->header('Cache-Control', 'private, no-store');
    }
}
