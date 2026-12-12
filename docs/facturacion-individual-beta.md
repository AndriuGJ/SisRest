# Facturación individual y resúmenes: configuración y pruebas

## Diagnóstico

SisRest implementa el consumo de la API de facturación mediante cliente HTTP moderno (`Illuminate\Http\Client\Http`). La emisión se realiza vía API HTTP, no vía protocolo SOAP. Esto elimina la dependencia histórica en `greenter/lite` y su lógica basada en tipos de operación SOAP (e.g., tipo `03`). El fallo de consulta de un ticket no demuestra que el XML de una factura o de una boleta individual sea incorrecto; el diagnóstico se basa en la respuesta HTTP/API. El lector del CDR solo admite la referencia corta (`Fxxx-correlativo`) al quitar el prefijo (`01-` o `03-`). El ZIP y la referencia deben corresponder exactamente al documento y al RUC.

La implementación actual utiliza servicios nativos de Laravel y librerías estándar de PHP, sin depender de paquetes de terceros históricos como `greenter/`. Composer declara explícitamente las extensiones SOAP, OpenSSL, DOM, XML, ZIP, cURL, mbstring y zlib, si son necesarias para la comunicación HTTP/XML, sin depender de `laravel-greenter`.

## Modalidades de envío

En **Configuración → Facturación** se guardan por separado:

- **Beta:** inicialmente individual para las nuevas boletas.
- **Producción:** inicialmente resumen diario. La opción individual es una declaración del administrador y no sustituye la autorización de SUNAT ni elimina el error 0111.

Al emitir se congela `configuracion_tributaria.modalidad_envio`. Cambiar la configuración solo afecta emisiones futuras. Ausencia de ese campo significa **boleta histórica por resumen**, sin migrar ni modificar su snapshot. Las facturas continúan siendo individuales.

| Documento | Operación | Resultado verificable |
|---|---|---|
| Factura individual | `sendBill` | ZIP del CDR correspondiente |
| Boleta individual | `sendBill` | ZIP del CDR correspondiente |
| Resumen diario | `sendSummary`, después `getStatus` | Ticket y posteriormente CDR del RC |

`XmlFiscal` sigue generando y firmando los Invoice UBL 2.1. `TransporteSunat` conserva la lógica de envío vía API HTTP, enviando el XML ya firmado, equivalente a la operación de envío vía API, sin volver a generarlo. Se mantiene este límite de transporte para conservar el ZIP recibido antes de interpretarlo y el diagnóstico seguro de los fallos HTTP/API, incluso cuando el CDR no pueda procesarse. No se crea una segunda conexión fiscal paralela.

El transporte distingue un nombre RC de un nombre de comprobante individual; el tipo `03` por sí solo ya no determina `sendSummary`. Las respuestas individuales sin CDR y los tickets inesperados no se convierten en aceptaciones. El lector propio comprueba ZIP, tamaño, XML, emisor, identidad y código. Código 0 con notas queda observado; sin notas, aceptado. Un CDR definitivo de rechazo conserva su contenido y causa. Un fallo HTTP/API o de lectura mantiene el resultado incierto y bloquea repetir el envío.

Las boletas individuales, incluidas las pendientes o inciertas, no son elegibles para el alta en un RC. Un RC ya reservado tampoco puede enviarse por la vía individual. No se modifica el RC histórico pendiente ni su ticket; sigue consultándose en **Facturación → Resúmenes diarios**.

Ver también [envío automático y trabajador con inicio en Ubuntu](envio-automatico-sunat.md).

## Uso desde SisRest

1. Guardar la modalidad del entorno y cargar el certificado/credenciales correspondientes.
2. Emitir desde el cobro o POS como hasta ahora. Se conserva la venta pagada y se firma el documento con los importes, descuentos, medios de pago e impuestos reales.
3. Las nuevas facturas y boletas individuales se programan automáticamente. El detalle en **Ventas → Comprobantes** sirve para seguimiento e incidencias; no requiere pulsar Enviar por cada venta. Una boleta por RC ofrece **Incluir en resumen diario**.
4. Revisar el estado SUNAT y el historial. El estado del pago es independiente y no se repite el cobro para resolver un error electrónico.

La programación automática se realiza al emitir, sin hacer esperar al cajero por la red. La atención, liberación de la mesa e impresión conservan su comportamiento. **Enviar en cola** se mantiene para incidencias seguras sin intentos anteriores. Mantener un trabajador:

```bash
php artisan queue:work sunat --queue=sunat --tries=1 --timeout=60
```

La conexión dedicada `sunat` usa base de datos, incluso si el proyecto tiene `QUEUE_CONNECTION=sync`. Las pantallas de seguimiento actualizan el resultado automáticamente. Sin trabajador, el documento permanece pendiente. Aunque se duplique una tarea, el intento persistido impide repetir el envío remoto. No usar `queue:retry` como sustituto de una conciliación de un envío incierto.

Los documentos individuales Beta inciertos no muestran una consulta a un endpoint de Producción. Si se capturó un CDR, **Reprocesar CDR almacenado** funciona también para boletas individuales: comprueba el SHA-256, conserva el diagnóstico original y no realiza tráfico a SUNAT.