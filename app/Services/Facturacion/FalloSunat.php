<?php

namespace App\Services\Facturacion;

use RuntimeException;
use Throwable;

/** Only catalogued, non-sensitive diagnostics may cross the transport boundary. */
final class FalloSunat extends RuntimeException
{
    private const CATALOGO = [
        'conexion_red' => ['conexion', 'No se pudo confirmar la conexión con la API de facturación.'],
        'http_servidor' => ['respuesta_http', 'La API de facturación informó un error del servidor.'],
        'http_cliente' => ['respuesta_http', 'La API de facturación informó un error de acceso o solicitud.'],
        'respuesta_invalida' => ['respuesta_sunat', 'La API respondió sin la estructura esperada de CDR, ticket o estado.'],
        'respuesta_rechazada' => ['respuesta_sunat', 'La API informó un rechazo del comprobante o resumen.'],
        'cdr_tamano' => ['cdr_local', 'El CDR supera el límite permitido.'],
        'cdr_archivo' => ['cdr_local', 'No se pudo escribir o leer el archivo temporal del CDR.'],
        'cdr_zip' => ['cdr_local', 'El CDR recibido no es un ZIP válido.'],
        'cdr_nombre' => ['cdr_local', 'El ZIP no contiene únicamente el XML esperado o excede el tamaño permitido.'],
        'cdr_xml' => ['cdr_local', 'El XML del CDR es inválido o contiene declaraciones no permitidas.'],
        'cdr_referencia' => ['cdr_local', 'El CDR no corresponde al emisor o documento enviado.'],
        'cdr_codigo' => ['cdr_local', 'El CDR contiene un código de respuesta inválido.'],
        'error_no_clasificado' => ['local_no_clasificado', 'Ocurrió un error no clasificado. Revise la etapa y la referencia de diagnóstico.'],
    ];

    public function __construct(public readonly string $tipo, public readonly ?string $codigoSunat = null, public readonly ?int $estadoHttp = null)
    {
        if (($estadoHttp !== null && ($estadoHttp < 400 || $estadoHttp > 599)) || ! isset(self::CATALOGO[$tipo]) || ($codigoSunat !== null && ! preg_match('/^\d{1,5}$/D', $codigoSunat))) {
            throw new \InvalidArgumentException('Diagnóstico fiscal inválido.');
        }
        parent::__construct(self::CATALOGO[$tipo][1]);
    }

    public static function desde(#[\SensitiveParameter] Throwable $error): self
    {
        return $error instanceof self ? $error : new self('error_no_clasificado');
    }

    /** @return array{categoria:string,tipo:string,codigo_sunat:?string,estado_http:?int,mensaje:string} */
    public function seguro(): array
    {
        return ['categoria' => self::CATALOGO[$this->tipo][0], 'tipo' => $this->tipo, 'codigo_sunat' => $this->codigoSunat, 'estado_http' => $this->estadoHttp, 'mensaje' => $this->getMessage()];
    }
}
