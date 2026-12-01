<div class="w-full min-w-0 space-y-5" @if($comprobante->envio_encolado_at && $comprobante->estado_sunat->value === 'pendiente' && !$comprobante->envio_cola_error) wire:poll.5s="actualizar" @endif>
    <header class="flex flex-wrap items-start justify-between gap-3"><div><flux:heading level="1" size="xl">{{ \App\Services\Facturacion\XmlFiscal::dato($comprobante,'tipo') === '01' ? 'Factura electrónica' : 'Boleta electrónica' }} {{ \App\Services\Facturacion\XmlFiscal::numero($comprobante) }}</flux:heading><flux:text class="mt-1">Emitida el {{ $comprobante->fecha_emision->format('d/m/Y') }} · {{ $comprobante->cobro?->folio() }}</flux:text></div><div class="flex gap-2"><flux:button wire:click="actualizar" icon="arrow-path" aria-label="Actualizar estado de facturación">Actualizar</flux:button><flux:button href="{{ route('comprobantes.index') }}" wire:navigate>Ver comprobantes</flux:button></div></header>
    @if($errors->any())<div role="alert" class="rounded-md border border-red-300 bg-red-50 p-3 text-sm text-red-800">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    @if(\App\Services\Facturacion\XmlFiscal::dato($comprobante,'entorno') === 'beta')<div class="rounded-md border border-amber-300 bg-amber-50 p-3 text-sm font-medium text-amber-900">BETA · DOCUMENTO DE PRUEBA SIN VALIDEZ TRIBUTARIA</div>@endif
    @if($comprobante->envio_encolado_at && $comprobante->estado_sunat->value === 'pendiente')<p class="border border-sky-200 bg-sky-50 p-3 text-sm text-sky-900">En cola SUNAT · El envío se realiza en segundo plano. Esta pantalla actualizará el resultado automáticamente.</p>@endif
    @if($comprobante->envio_cola_error)<p role="alert" class="border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900">{{ $comprobante->envio_cola_error }}</p>@endif
    @if($asignacion = $comprobante->resumenActivo)<div class="border border-zinc-200 p-3 text-sm">Boleta vinculada a <a class="underline" href="{{ route('resumenes.ver',$asignacion->resumen_diario_id) }}" wire:navigate>su resumen diario</a>. El envío y la consulta se gestionan allí.</div>@endif
    @if(\App\Services\Facturacion\XmlFiscal::numeroFiscal($comprobante) !== \App\Services\Facturacion\XmlFiscal::numero($comprobante))<p class="text-xs text-zinc-500">Identidad fiscal original: {{ \App\Services\Facturacion\XmlFiscal::numeroFiscal($comprobante) }}. Se conserva el XML firmado original.</p>@endif
    <section class="grid gap-4 rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700 sm:grid-cols-2"><div><p class="text-xs text-zinc-500">Emisor</p><p class="mt-1 font-medium">{{ $comprobante->emisor['razon_social'] }}</p><p>RUC {{ $comprobante->emisor['ruc'] }}</p><p>{{ $comprobante->emisor['direccion'] }}</p></div><div><p class="text-xs text-zinc-500">Cliente</p><p class="mt-1 font-medium">{{ $comprobante->receptor['nombre'] }}</p><p>{{ $comprobante->receptor['tipo'] === '6' ? 'RUC' : ($comprobante->receptor['tipo'] === '1' ? 'DNI' : 'Sin documento') }} {{ $comprobante->receptor['numero'] }}</p><p>{{ $comprobante->receptor['direccion'] }}</p></div></section>
    <section class="space-y-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"><div class="flex flex-wrap items-center justify-between gap-3"><div><p class="text-xs text-zinc-500">Estado del cobro: {{ $comprobante->cobro?->estado->value ?? 'Sin cobro' }} · Modalidad: {{ \App\Services\Facturacion\ModalidadBoletas::resumen($comprobante) ? 'Resumen diario' : 'Individual' }}</p><p class="mt-1 font-semibold">SUNAT: <x-estado :estado="$comprobante->estado_sunat->value">{{ ucfirst($comprobante->estado_sunat->value) }}</x-estado></p></div><div class="flex flex-wrap gap-2">@can('comprobantes.emitir')@if($comprobante->envios->isEmpty() && !$comprobante->resumenActivo && !$comprobante->envio_encolado_at)@if(\App\Services\Facturacion\ModalidadBoletas::resumen($comprobante))<flux:button href="{{ route('resumenes.index') }}" wire:navigate>Incluir en resumen diario</flux:button>@else<flux:button variant="primary" wire:click="solicitarEnvio" wire:loading.attr="disabled">Enviar a SUNAT</flux:button><flux:button wire:click="solicitarEnvioCola" wire:loading.attr="disabled">Enviar en cola</flux:button>@endif@endif @endcan
        @can('comprobantes.ver')@if($comprobante->envios->isNotEmpty() && (\App\Services\Facturacion\ModalidadBoletas::resumen($comprobante) || $comprobante->entorno === 'produccion') && !in_array($comprobante->estado_sunat->value,['aceptado','observado','rechazado'],true))<flux:button wire:click="consultar" wire:loading.attr="disabled">Consultar resultado</flux:button>@endif @endcan</div></div><p class="text-xs text-zinc-500">El pago y la respuesta de SUNAT se controlan por separado. Un ticket de resumen todavía no es un CDR de aceptación. Un resultado incierto requiere consulta o conciliación antes de repetir un envío.</p>
        @if(\App\Services\Facturacion\ModalidadBoletas::resumen($comprobante) && $comprobante->estado_sunat->value === 'enviado')<p class="text-xs text-amber-800">Resumen recibido; pendiente de CDR verificable. Un fallo de consulta conserva el ticket y permite volver a consultar, sin reenviar el resumen.</p>@endif
        <div class="flex flex-wrap gap-2">
            <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="blue" icon="document-text"
                href="{{ route('comprobantes.archivo', [$comprobante, 'pdf']) }}" target="_blank" rel="noopener">Ver PDF</flux:button>
            <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="indigo" icon="arrow-down-tray"
                href="{{ route('comprobantes.archivo', [$comprobante, 'xml']) }}">Descargar XML</flux:button>
            @if ($comprobante->cdr_ruta)
                <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="violet" icon="arrow-down-tray"
                    href="{{ route('comprobantes.archivo', [$comprobante, 'cdr']) }}">Descargar CDR</flux:button>
            @endif
            @can('impresion.tickets')
                <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="amber" icon="printer"
                    href="{{ route('comprobantes.imprimir', $comprobante) }}" wire:navigate>Imprimir comprobante</flux:button>
            @endcan
            <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="green" icon="chat-bubble-left"
                wire:click="abrirWhatsapp">Enviar a WhatsApp</flux:button>
            @if ($comprobante->cobro)
                <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="cyan" icon="receipt-percent"
                    href="{{ route('pos.cobro', $comprobante->cobro) }}" wire:navigate>Ver cobro original</flux:button>
            @endif
        </div>
    </section>
    <section class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700"><div class="overflow-x-auto"><table class="min-w-[42rem] w-full text-left text-sm"><thead class="border-b bg-zinc-50 text-xs text-zinc-500 dark:bg-zinc-900"><tr><th class="p-3">Descripción</th><th>Cantidad</th><th>Afectación</th><th>Base</th><th>IGV</th><th class="p-3 text-right">Total</th></tr></thead><tbody>@foreach($comprobante->detalles as $detalle)<tr class="border-b border-zinc-100 dark:border-zinc-800"><td class="p-3">{{ $detalle->descripcion }}</td><td>{{ \App\Support\Cantidad::mostrar($detalle->cantidad) }}</td><td>{{ $detalle->tipo_afectacion_igv }}</td><td>{{ $detalle->base_imponible }}</td><td>{{ $detalle->impuestos }}</td><td class="p-3 text-right">{{ $detalle->total }}</td></tr>@endforeach</tbody></table></div><dl class="space-y-2 p-4 text-sm"><div class="flex justify-between"><dt>Valor de venta</dt><dd>S/ {{ $comprobante->valor_venta }}</dd></div><div class="flex justify-between"><dt>IGV e IPM de operaciones pagadas</dt><dd>S/ {{ $comprobante->impuestos }}</dd></div><div class="flex justify-between"><dt>Operaciones gratuitas (referencial)</dt><dd>S/ {{ $comprobante->operaciones_gratuitas }}</dd></div><div class="flex justify-between text-lg font-semibold"><dt>Total</dt><dd>S/ {{ $comprobante->total }}</dd></div></dl></section>
    <section class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"><flux:heading level="2">Historial de envío</flux:heading><div class="mt-3 divide-y text-sm">@forelse($comprobante->envios as $envio)<div class="space-y-1 py-3"><p class="font-medium">Intento {{ $envio->intento }} · {{ str_replace('_',' ',$envio->estado->value) }}</p><p class="text-xs text-zinc-500">{{ $envio->xml_nombre }} · {{ $envio->iniciado_at?->format('d/m/Y H:i:s') }}</p>@if($envio->ticket)<p>Ticket: {{ $envio->ticket }}</p>@endif @if($envio->codigo_respuesta !== null)<p>Código: {{ $envio->codigo_respuesta }}</p>@endif<p class="whitespace-pre-line">{{ $envio->mensaje }}</p>@foreach(['diagnostico_envio' => 'Diagnóstico del envío', 'diagnostico_consulta' => 'Último fallo de consulta'] as $campo => $etiqueta)
                    @if($diagnostico = $envio->getAttribute($campo))
                        <div class="mt-2 border border-amber-200 bg-amber-50 p-3 text-xs text-amber-950">
                            <p class="font-semibold">{{ $etiqueta }}: {{ $diagnostico['categoria'] }} · {{ $diagnostico['tipo'] }}</p>
                            <p>{{ $diagnostico['mensaje'] }}</p>
                            <p>Etapa: {{ $diagnostico['etapa'] }}@if($diagnostico['metodo_soap'] ?? null) · {{ $diagnostico['metodo_soap'] }} · {{ $diagnostico['servicio'] }}@endif @if($diagnostico['estado_http'] ?? null) · HTTP (motivo nativo) {{ $diagnostico['estado_http'] }}@endif@if($diagnostico['codigo_sunat'] !== null) · Código SOAP: {{ $diagnostico['codigo_sunat'] }}@endif</p>
                            <p class="break-all">Referencia: {{ $diagnostico['referencia'] }} · {{ $diagnostico['fecha'] }}</p>
                        </div>
                    @endif
                @endforeach
                @if($envio->estado->value === 'resultado_incierto' && !$envio->diagnostico_envio)
                    <p class="text-xs text-amber-800">Este intento no conserva un diagnóstico técnico original. La actualización no puede reconstruir el error anterior. No repitas el envío.</p>
                @endif
                @if($envio->cdr_recibido_ruta && !$envio->cdr_ruta)<p class="text-xs text-zinc-500">Respuesta conservada en almacenamiento privado para diagnóstico local; todavía no es un CDR validado.</p>@endif
                @can('comprobantes.emitir')
                    @if(! \App\Services\Facturacion\ModalidadBoletas::resumen($comprobante) && $comprobante->estado_sunat->value === 'desconocido' && $envio->estado->value === 'resultado_incierto' && !$envio->consultando && $envio->cdr_recibido_ruta && $envio->cdr_recibido_sha256)
                        <flux:button wire:click="solicitarReprocesamiento({{ $envio->id }})" wire:loading.attr="disabled" icon="document-check">Reprocesar CDR almacenado</flux:button>
                    @endif
                @endcan
                @if($envio->xml_ruta && \App\Services\Facturacion\ModalidadBoletas::resumen($comprobante))<a class="inline-block underline" href="{{ route('comprobantes.archivo',[$comprobante,'resumen']) }}">Descargar resumen firmado</a>@endif</div>@empty<p class="py-3 text-zinc-500">Documento firmado, pendiente de envío.</p>@endforelse</div></section>
    <p class="break-all text-xs text-zinc-500">Hash del documento: {{ $comprobante->hash_documento }}</p>
    <flux:modal wire:model="showWhatsapp" class="w-full md:max-w-md">
        @if ($enlaceWhatsapp)
            <div class="space-y-4" x-data>
                <flux:heading size="lg">Enviar a WhatsApp</flux:heading>
                <flux:text>Destino: {{ $telefonoWhatsapp }}. Descarga el PDF de 80 mm y adjúntalo como documento en el chat antes de enviarlo.</flux:text>
                <a x-ref="pdf" class="text-sm underline underline-offset-2" href="{{ route('comprobantes.archivo', [$comprobante, 'pdf-80mm']) }}" download>Descargar PDF de 80 mm</a>
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button wire:click="cambiarTelefonoWhatsapp">Cambiar número</flux:button>
                    <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="green" icon="chat-bubble-left"
                        :href="$enlaceWhatsapp" target="_blank" rel="noopener noreferrer"
                        x-on:click="$refs.pdf.click()">Abrir WhatsApp y descargar PDF</flux:button>
                </div>
            </div>
        @else
            <form wire:submit="prepararWhatsapp" class="space-y-4">
                <flux:heading size="lg">Enviar a WhatsApp</flux:heading>
                <flux:input wire:model="telefonoWhatsapp" type="tel" label="Número de WhatsApp"
                    placeholder="987 654 321 o +51 987 654 321" maxlength="40" required />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button type="button">Cancelar</flux:button></flux:modal.close>
                    <flux:button type="submit" variant="primary">Preparar mensaje</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
