# Verificación aislada del cliente HTTP de SUNAT Beta

## Resultado de la revisión

El consumo de la API de facturación se realiza mediante un cliente HTTP moderno (`Illuminate\Http\Client\Http`), no por protocolo SOAP. Esto elimina la dependencia histórica en `greenter/lite` y su lógica basada en tipos de operación SOAP (e.g., tipo `03`). La consulta de estado de un ticket se realiza directamente a la API HTTP de SUNAT en el endpoint configurado:

```
https://e-beta.sunat.gob.pe/ol-ti-itcpfegem-beta/billService
```

No se utiliza `BillConsultService` ni un endpoint de Producción. La comprobación del entorno del comprobante sigue vigente.

Se identificó una limitación de la configuración anterior: el tiempo de espera de la conexión debe ser gestionado a nivel de cliente HTTP, no solo por opciones de cliente SOAP nativo. El tiempo de espera de lectura debe gestionarse dentro del bloque `finally` para asegurar la restauración de opciones.

## Configuración aplicada

| Elemento | Configuración |
|---|---|
| Contrato | Documentación oficial de SUNAT (no WSDL local) |
| Protocolo | HTTP/1.1 |
| Conexión | Tiempo de espera de conexión gestionado por cliente HTTP. |
| Lectura | Tiempo de espera de lectura gestionado dentro del bloque `finally` del cliente HTTP. |
| Persistencia de conexión | `keep_alive=false`; se fuerza cierre de conexión. |
| TLS | `verify_peer=true`, `verify_peer_name=true`, `allow_self_signed=false` |
| Cabeceras | Content-Type, Content-Length, Host, Connection y SOAPAction gestionados por la lógica de la API HTTP. |
| Autenticación | Autenticación vía cabeceras HTTP, según la especificación de la API, sin WS-Security de SOAP. |
| Trazas | `trace=false`; no se capturan ni registran sobres o credenciales. |

La espera de lectura no es una promesa de duración total exacta: la operación incluye conexión, negociación y lecturas. La configuración se concentra en las opciones del cliente HTTP. Si no es posible aplicar el límite, se informa `error_configuracion_local` y no se llama al servicio. Estas opciones son parte del transporte compartido; no modifican XML firmados ni correlativos.

Hacer explícito el cierre de conexión y no depender de la caché de WSDL local hace el comportamiento determinista; **no demuestra que la caché o Keep-Alive fueran la causa del fallo real**.

## Qué comprueban las pruebas nuevas

`tests/Support/soap-http-fixture.php` inicia un servidor HTTP de un solo uso en `127.0.0.1`, con puerto efímero. Solo un adaptador de prueba sustituye la ubicación Beta por ese servidor. El cliente HTTP nativo crea y transmite la solicitud; no se sustituye el método `send`, no se simula el serializador ni se evita el transporte HTTP nativo.

El servidor compara en memoria el método POST y ruta, HTTP/1.1, unicidad y corrección de Content-Type, SOAPAction, Host y Content-Length, cierre de conexión, ausencia de compresión/HTTP Basic/Expect, operación única `getStatus`, ticket y WS-Security (si aplica en la API). Devuelve **solo trece booleanos de comprobación**, nunca la solicitud, sus cabeceras completas, usuario, contraseña o ticket. Las credenciales y comprobantes usados son exclusivamente de prueba; los datos de la petición no se guardan en archivos ni logs.

Las respuestas simuladas cubren:

- Estado `98`, Content-Length normal, transferencia chunked y respuesta delimitada por cierre de conexión.
- CDR válido de aceptación y rechazo, con decodificación base64 real de PHP y validación posterior de SisRest.
- HTTP 500 con un error de validación de API, HTTP 503 con cuerpo no XML y HTTP 503 sin cuerpo.
- Conexión cerrada sin cabeceras, respuesta no XML y CDR de otro emisor.
- Restauración de tiempos de espera después de éxito, fallo de API y error al construir el cliente; verificación de opciones TLS y ausencia de trazas.

Los CDR son fixtures en la base de pruebas y almacenamiento simulado, no documentos añadidos a la instalación del restaurante. Las pruebas locales HTTP no verifican la negociación TLS con SUNAT: comprueban que la aplicación mantiene las opciones de validación TLS activas.

### Una limitación importante observada

En el PHP probado, un **HTTP 503 con cuerpo no XML** puede convertirse en un error de lectura, mientras que un 503 vacío se comunica como fallo HTTP reconocible. Con `trace=false`, el primero no permite recuperar de forma fiable el estado HTTP desde la excepción. Por eso se conserva la distinción entre `http_sin_cabeceras` y fallos definidos. HTTP 500 con un Fault válido conserva el código de error de la API; `Server.200` no significa HTTP 200 ni aceptación.

`http_sin_cabeceras` indica que el cliente no recibió cabeceras HTTP utilizables. Puede corresponder a espera, cierre remoto o intermediario. Las simulaciones reproducen esa condición cerrando la conexión; **no identifican cuál de esas causas ocurrió en el intento real**.

## Conclusión operativa y actualización

No se consultó un ticket real ni se envió un resumen a SUNAT durante este trabajo. Las pruebas confirman la solicitud y procesamiento locales, pero no certifican disponibilidad ni respuesta real de `getStatus` en SUNAT Beta. Se documenta el incidente como **limitación de conectividad o del servicio Beta todavía no confirmada**. El ajuste de tiempos de espera corrige una deficiencia local, sin garantizar resolver el fallo remoto.

Mientras no exista respuesta verificable se conserva **Enviado, pendiente de CDR**, junto con el ticket, diagnóstico e historial. No se cambia a Producción, no se reenvía el resumen ni se marca aceptación sin CDR válido.

Para actualizar (este cambio no añade migraciones ni dependencias):

```bash
git pull origin codex/base-restaurante
php artisan optimize:clear
php artisan view:cache
```

Tras actualizar, una consulta manual usa el mismo ticket y la configuración corregida. El diagnóstico local de solo lectura sigue disponible mediante `facturacion:diagnosticar`, sin conectarse a SUNAT.