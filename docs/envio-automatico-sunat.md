# Envío automático a SUNAT después de emitir

## Comportamiento

Cada factura nueva y cada boleta nueva de modalidad **individual** se firma y se programa automáticamente en la cola `sunat`. Aplica al POS (mesas, venta rápida, delivery, cuenta dividida) y a la emisión desde Ventas, porque la programación está centralizada en `EmitirComprobante`. No es necesario abrir Comprobantes y pulsar Enviar por cada venta.

El cobro conserva su flujo de impresión y liberación de mesa. No se realiza una llamada SOAP desde la petición del cajero: un trabajador procesa el XML firmado en segundo plano y utiliza el mismo `EnviarComprobante` ya probado. Un CDR verificable determina aceptado, observado o rechazado; un resultado incierto queda protegido frente a reenvíos.

En el resultado del cobro, detalle y listado de comprobantes se muestra **En cola** mientras está pendiente. Las pantallas actualizan el resultado automáticamente mientras hay una tarea pendiente visible. Abrir o refrescar la página no programa tareas.

Las boletas de modalidad **resumen diario** permanecen pendientes de agrupar. Las notas de venta internas no generan un envío SUNAT. No se automatiza el envío de RC ni sus consultas en esta entrega.

## Integridad y errores

`ProgramarEnvioSunat` bloquea el comprobante, comprueba permisos y rechaza documentos ya encolados, con intentos anteriores, asociados a un resumen o con resultado diferente de pendiente. La columna `envio_encolado_at` identifica la reserva. La tarea solo contiene IDs de comprobante y usuario; no incluye SOL, certificado ni XML.

La conexión `sunat` es de tipo **database**, con la misma base de datos predeterminada que el comprobante y la tabla existente `jobs`. No depende de `QUEUE_CONNECTION=sync` ni de `DB_QUEUE_CONNECTION`. Tanto la fila del documento como su tarea se insertan en la misma transacción. Se usa `beforeCommit` para insertar **la fila de cola**, no para ejecutar el envío: otro proceso solo podrá leerla después del commit. Si se revierte la emisión, también se revierte la tarea. Así se evita un hueco entre confirmar el documento y programarlo.

Una falla al insertar en la base de la cola revierte la emisión y su correlativo. El cobro ya registrado se conserva y el proceso existente puede continuarse sin cobrar otra vez. No se oculta esa falla local como si el envío se hubiera programado.

El trabajador tiene un intento automático, timeout de 60 segundos y falla al excederlo. La reserva de lectura vence a los 120 segundos, por encima de ese timeout. Se mantienen los límites de conexión SOAP existentes. El permiso del usuario se vuelve a comprobar al ejecutar la tarea.

Si una tarea falla **antes de crear cualquier intento fiscal**, se libera únicamente su reserva de cola, se deja pendiente el documento y se muestra un mensaje seguro para revisar configuración/permisos antes de encolarlo otra vez. Si ya existe un intento, jamás se desbloquea por ese mecanismo: podría haber llegado a SUNAT. El envío incierto no se reintenta automáticamente y conserva XML, número, CDR capturado e historial.

No se recorren ni encolan documentos antiguos al migrar, abrir páginas o iniciar el trabajador. Los documentos históricos mantienen su tratamiento anterior. Las tareas manuales ya existentes pueden ser consumidas por el trabajador, pero el servicio impide repetir solicitudes que ya tengan intento.

## Actualización

En la máquina que ejecuta Laravel, durante una pausa de operaciones:

```bash
php artisan down
git pull origin codex/base-restaurante
composer install
php artisan migrate --force
php artisan optimize:clear
npm ci
npm run build
php artisan view:cache
php artisan up
```

Migración nueva: `2026_11_28_000085_cola_automatica_sunat.php`. Agrega únicamente `envio_encolado_at` y `envio_cola_error` a comprobantes, inicialmente nulos. No renumera, firma, envía ni cambia estados de registros existentes. No hay dependencias nuevas. No ejecutar `migrate:fresh`.

## Inicio automático en Ubuntu

Desde la carpeta de SisRest, con el usuario habitual que ejecuta el proyecto (sin sudo):

```bash
php artisan facturacion:worker --instalar
systemctl --user status sisrest-sunat
```

El instalador utiliza las rutas reales del proyecto y del PHP con que se invoca Artisan, incluyendo espacios. Crea `~/.config/systemd/user/sisrest-sunat.service` (o el directorio XDG correspondiente), recarga systemd y lo activa. No guarda credenciales en la unidad, no modifica la configuración de SUNAT y no reemplaza una unidad existente con contenido diferente. Si no hay una sesión systemd de usuario disponible, informa el problema antes de escribir.

La unidad inicia con la sesión de usuario y reinicia el trabajador si termina. Para que se ejecute desde el arranque aunque no se haya iniciado sesión, habilitar el servicio persistente del usuario:

```bash
sudo loginctl enable-linger "$USER"
```

Este último comando configura systemd del equipo, no cambia SisRest. No es necesario ejecutar un trabajador en cada PC del cajero: solo en el servidor/máquina que aloja Laravel. El instalador no se ejecutó sobre el equipo del usuario durante el desarrollo; debe ejecutarse localmente al actualizar.

Se puede revisar la unidad sin instalarla:

```bash
php artisan facturacion:worker
```

## Operación del trabajador

Comprobación manual o para otros sistemas operativos, manteniendo esa consola abierta:

```bash
php artisan queue:work sunat --queue=sunat --sleep=2 --tries=1 --timeout=60
```

Con la unidad de Ubuntu no hace falta dejar una terminal abierta. Comandos de administración:

```bash
systemctl --user restart sisrest-sunat
systemctl --user stop sisrest-sunat
journalctl --user -u sisrest-sunat -n 50 --no-pager
```

Después de futuras actualizaciones de código, reiniciar el servicio para cargar la versión nueva. Detenerlo conserva las tareas pendientes; no elimina ventas ni documentos. Si hay un trabajador anterior escuchando `database --queue=sunat`, usar preferentemente la conexión dedicada `sunat`, especialmente si `DB_QUEUE_CONNECTION` fue personalizado. La idempotencia fiscal sigue protegiendo aunque por error haya dos trabajadores.

## Comprobación manual

1. Verificar Beta y modalidad Individual en Configuración de facturación y confirmar que el trabajador está activo.
2. Cobrar un pedido nuevo con Boleta desde POS, como siempre. Debe imprimirse y liberarse o mantenerse la mesa según la opción elegida; el cobro no espera a SUNAT.
3. En el resultado aparecerá En cola y luego el estado que determine el CDR. No pulsar Enviar manualmente.
4. Repetir con una Factura nueva. Revisar en Ventas el XML, CDR y un solo intento por documento.
5. Comprobar una Nota de venta interna: no debe crearse una tarea fiscal.
6. Para observar una tarea pendiente sin tráfico de prueba adicional, detener el trabajador, emitir una prueba Beta y confirmar que permanece En cola. Al iniciar nuevamente el trabajador procesará esa tarea pendiente.
7. Si ocurre un resultado incierto, revisar su diagnóstico y conciliarlo; no crear otro comprobante ni repetir el cobro para resolverlo.

Producción conserva sus validaciones y confirmaciones existentes. La automatización no habilita Producción ni transforma las boletas por RC en individuales. No se enviaron documentos reales durante esta implementación.

## Archivos

Creados: `app/Services/Facturacion/ProgramarEnvioSunat.php`, `app/Console/Commands/ConfigurarWorkerSunat.php`, migración 000085 y esta guía.

Modificados: `EmitirComprobante`, `EnviarComprobanteSunat` (job), modelo `Comprobante`, componentes `ComprobantePantalla` y `EmisionCobro`, `config/queue.php`, vistas de resultado de cobro/listado/detalle fiscal, guía de facturación individual, pruebas `EmisionTest.php` y `fiscal-concurrency.php`.

Referencias primarias de infraestructura: [Laravel 13: colas y transacciones](https://laravel.com/docs/13.x/queues) y [systemd: loginctl enable-linger](https://www.freedesktop.org/software/systemd/man/latest/loginctl.html).

## Validación

- Suite completa: **661 pruebas, 653 aprobadas, 8 omitidas, 0 fallos; 4863 aserciones**.
- Prueba de integración aislada con `queue:work sunat --once`: consume la tarea automática, verifica un CDR simulado, actualiza el documento y no programa otra tarea al repetir la emisión.
- **12 comprobaciones de concurrencia aprobadas** en MariaDB desechable: incluyen una sola tarea automática ante dos emisiones concurrentes, un único envío y protección de resultados inciertos. El script también conserva las verificaciones de RC existentes.
- PHPStan: **0 errores**. Pint, compilación de vistas y `npm run build`: correctos.
- Se comprobó la reversión conjunta de comprobante/correlativo/tarea, independencia de `QUEUE_CONNECTION=sync`, permisos revocados, recuperación de fallos previos al intento, ausencia de programación para RC y documentos históricos, y vista previa inocua de la unidad.
- No se ejecutaron envíos reales a SUNAT ni se instaló un servicio en el equipo del usuario desde este entorno. Los CDR de pruebas permanecieron en la base/almacenamiento de pruebas.

## Corrección de rutas con espacios en la unidad

El instalador anterior entrecomillaba `WorkingDirectory`, pero esa directiva toma una ruta literal y no elimina las comillas como `ExecStart`. Por eso systemd rechazaba rutas como `/home/andriu/Documentos/PROYECTOS LARAVEL/TID/SisRest` como no absolutas. Se corrigió utilizando la ruta literal sin comillas en `WorkingDirectory`, manteniendo el tratamiento independiente de los argumentos de `ExecStart`.

Si ya se creó la unidad defectuosa con el instalador anterior, actualizar y repetir:

```bash
git pull origin codex/base-restaurante
php artisan optimize:clear
php artisan facturacion:worker --instalar
systemctl --user status sisrest-sunat --no-pager -l
```

El comando reconoce exactamente su unidad anterior, guarda una copia `.bak-*`, escribe la versión corregida, recarga systemd y la activa. Sigue rechazando reemplazar unidades con personalizaciones ajenas a la plantilla. No se necesitan nuevas migraciones ni cambios de facturación para esta corrección.

Validación de esta corrección: **11 pruebas aprobadas, 28 aserciones**, incluyendo cuatro rutas interpretadas por `systemd-analyze verify` (con espacios, porcentajes, dólares, comillas y barras). Se comprobó tanto la sintaxis como el directorio interpretado por systemd, además del reconocimiento de la plantilla anterior y la protección de unidades modificadas. No se inició ningún servicio ni se enviaron documentos en estas pruebas.
