<?php

namespace App\Services\Facturacion;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class ApiFacturacion
{
    public static function habilitadaPara(string $entorno): bool
    {
        $url = config('services.facturacion.url');

        return $entorno === config('services.facturacion.entorno') && is_string($url)
            && filter_var($url, FILTER_VALIDATE_URL) !== false && parse_url($url, PHP_URL_SCHEME) === 'https';
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{nombre_xml: ?string, estado: string, codigo_error: ?string, mensaje_sunat: ?string, hash_cpe: ?string, xml: ?string, cdr: ?string}
     */
    public function enviar(#[\SensitiveParameter] array $datos): array
    {
        $resultado = $this->solicitar($datos);
        if (! array_is_list($resultado) || count($resultado) !== 1 || ! is_array($resultado[0])) {
            throw new RuntimeException('La respuesta de la API de facturación no contiene un resultado verificable.');
        }

        $documento = $resultado[0];
        $estado = $this->estado($documento);
        if ($estado === null || trim($estado) === '') {
            throw new RuntimeException('La respuesta de la API de facturación no contiene un resultado verificable.');
        }

        return [
            'nombre_xml' => $this->texto($documento, 'nombre_xml'),
            'estado' => $estado,
            'codigo_error' => $this->texto($documento, 'codigo_error') ?? $this->texto($documento, 'cod_error'),
            'mensaje_sunat' => $this->texto($documento, 'mensaje_sunat') ?? $this->texto($documento, 'mensaje_error'),
            'hash_cpe' => $this->texto($documento, 'hash_cpe'),
            'xml' => $this->enlace($documento, 'xml'),
            'cdr' => $this->enlace($documento, 'cdr'),
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<array-key, mixed>
     */
    public function solicitar(#[\SensitiveParameter] array $datos): array
    {
        $url = config('services.facturacion.url');
        if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Configura una URL HTTPS para la API de facturación.');
        }

        try {
            $respuesta = Http::asJson()->acceptJson()->withoutRedirecting()
                ->connectTimeout(5)->timeout(30)->post($url, $datos);
        } catch (ConnectionException) {
            throw new FalloSunat('conexion_red');
        }

        if (! $respuesta->successful()) {
            $estado = $respuesta->status();
            throw match (true) {
                $estado >= 500 && $estado <= 599 => new FalloSunat('http_servidor', estadoHttp: $estado),
                $estado >= 400 && $estado <= 499 => new FalloSunat('http_cliente', estadoHttp: $estado),
                default => new FalloSunat('respuesta_invalida'),
            };
        }

        $resultado = $respuesta->json();
        if (! is_array($resultado) || $resultado === []) {
            throw new RuntimeException('La API de facturación devolvió una respuesta vacía o inválida.');
        }

        return $resultado;
    }

    /** @param array<string, mixed> $datos */
    public function ticketResumen(#[\SensitiveParameter] array $datos, string $nombre): string
    {
        $resultado = $this->respuestaResumen($datos);
        $estado = $resultado['estado'] ?? null;
        if (! in_array($estado, [1, '1'], true)) {
            // A scalar state is a verdict from the provider; anything else is a malformed answer.
            if (! is_scalar($estado)) {
                throw new FalloSunat('respuesta_invalida');
            }

            throw new FalloSunat('respuesta_rechazada', $this->codigoProveedor($resultado));
        }

        $ticket = $resultado['ticket'] ?? null;
        if (($resultado['cod_error'] ?? null) !== '' || ($resultado['nombre_xml'] ?? null) !== $nombre
            || ! is_string($ticket) || ! preg_match('/^[0-9]{1,100}$/D', $ticket)) {
            throw new FalloSunat('respuesta_invalida');
        }

        return $ticket;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array{mensaje:string, xml:?string, cdr:string}|null
     */
    public function cdrResumen(#[\SensitiveParameter] array $datos, string $nombre): ?array
    {
        $resultado = $this->respuestaResumen($datos);
        if (! in_array($resultado['estado'] ?? null, [1, '1'], true) || ! in_array($resultado['codigo_sunat'] ?? null, [0, '0'], true)) {
            return null;
        }
        $nombreXml = $this->texto($resultado, 'nombre_xml');
        $cdr = $this->enlace($resultado, 'cdr');
        if (preg_replace('/\.xml$/i', '', $nombreXml ?? '') !== $nombre
            || $cdr === null || ! $this->archivoResumen($cdr, 'R-'.$nombre)) {
            throw new FalloSunat('respuesta_invalida');
        }
        $xml = $this->enlace($resultado, 'xml');

        return [
            'mensaje' => $this->texto($resultado, 'mensaje_sunat') ?? 'Resumen aceptado por SUNAT.',
            'xml' => $xml !== null && $this->archivoResumen($xml, $nombre) ? $xml : null,
            'cdr' => $cdr,
        ];
    }

    private function archivoResumen(string $url, string $nombre): bool
    {
        return preg_replace('/\.(xml|zip)$/i', '', basename((string) parse_url($url, PHP_URL_PATH))) === $nombre;
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function respuestaResumen(#[\SensitiveParameter] array $datos): array
    {
        $respuesta = $this->solicitar($datos);
        if (! array_is_list($respuesta) || count($respuesta) !== 1 || ! is_array($respuesta[0])) {
            throw new FalloSunat('respuesta_invalida');
        }

        return $respuesta[0];
    }

    /**
     * The provider serialises the state as a number, while the transport contract expects text.
     *
     * @param  array<string, mixed>  $documento
     */
    private function estado(array $documento): ?string
    {
        $estado = $documento['estado'] ?? null;

        return is_int($estado) || is_string($estado) ? (string) $estado : null;
    }

    /**
     * Recovers only the trailing SUNAT code of a provider fault code such as `soap-env:Client.2016`.
     *
     * @param  array<string, mixed>  $resultado
     */
    private function codigoProveedor(array $resultado): ?string
    {
        $codigo = $resultado['cod_error'] ?? null;

        return is_string($codigo) && preg_match('/(\d{1,5})$/D', $codigo, $coincidencia) === 1 ? $coincidencia[1] : null;
    }

    /** @param array<string, mixed> $documento */
    private function texto(array $documento, string $campo): ?string
    {
        $valor = $documento[$campo] ?? null;

        return is_string($valor) && trim($valor) !== '' ? $valor : null;
    }

    /** @param array<string, mixed> $documento */
    private function enlace(array $documento, string $campo): ?string
    {
        $valor = $this->texto($documento, $campo);
        if ($valor !== null && (! filter_var($valor, FILTER_VALIDATE_URL) || parse_url($valor, PHP_URL_SCHEME) !== 'https')) {
            throw new RuntimeException('La API de facturación devolvió un enlace de archivo inválido.');
        }

        return $valor;
    }
}
