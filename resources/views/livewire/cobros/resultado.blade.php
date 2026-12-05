@php
    $ticketAlternativo = $trabajo
        && in_array($trabajo->estado->value, ['error', 'resultado_incierto'], true)
        && ($trabajo->contenido['version'] ?? null) === 1
        && auth()->user()->can('impresion.tickets');
@endphp

<div @if($comprobante?->envio_encolado_at && $comprobante->estado_sunat->value === 'pendiente' && !$comprobante->envio_cola_error) wire:poll.5s @endif
    class="mx-auto grid max-w-6xl items-start gap-5 px-4 py-6 sm:px-6 lg:py-10 {{ $ticketAlternativo ? 'lg:grid-cols-[minmax(0,1fr)_23rem]' : '' }}">
    <section class="cobro-resultado-panel mx-auto w-full max-w-3xl overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-emerald-100 bg-emerald-50 px-5 py-5 sm:px-6 dark:border-emerald-900 dark:bg-emerald-950/50">
            <div class="flex items-center gap-3">
                <div class="cobro-resultado-panel grid size-10 shrink-0 place-items-center rounded-lg bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-200">
                    <flux:icon.check-circle class="size-6" />
                </div>
                <div>
                    <flux:heading level="1" size="xl">Cobro registrado</flux:heading>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-300">{{ $cobro->folio() }} · {{ $cobro->caja_nombre }}</p>
                </div>
            </div>
            <x-estado :estado="$pedido->estado->value">{{ $pedido->estado->value === 'cerrado' ? 'Atención cerrada' : 'Atención vigente' }}</x-estado>
        </header>

        <div class="space-y-5 px-5 py-5 sm:px-6">
            <dl class="grid grid-cols-2 gap-4 border-b border-zinc-200 pb-4 dark:border-zinc-700">
                <div><dt class="text-sm text-zinc-500">Total cobrado</dt><dd class="mt-1 text-2xl font-bold tabular-nums">S/ {{ $cobro->total }}</dd></div>
                <div><dt class="text-sm text-zinc-500">Vuelto</dt><dd class="mt-1 text-2xl font-semibold tabular-nums">S/ {{ $cobro->pagos->reduce(fn ($suma, $pago) => bcadd($suma, $pago->vuelto, 2), '0.00') }}</dd></div>
            </dl>

            <div class="space-y-2 text-sm">
                <p>Documento: <strong>{{ $proceso?->documento === '01' ? 'Factura' : ($proceso?->documento === '03' ? 'Boleta' : 'Nota de venta · sin valor tributario') }}</strong></p>
                @if ($comprobante)
                    <p>{{ \App\Services\Facturacion\IdentidadComprobante::numero($comprobante) }} · SUNAT: {{ $comprobante->estado_sunat->value === 'pendiente' && $comprobante->envio_encolado_at ? 'En cola · envío automático' : $comprobante->estado_sunat->value }}</p>
                @endif
                @if ($trabajo)
                    <p class="flex flex-wrap items-center gap-2">Impresora: {{ $trabajo->configuracion['nombre'] ?? '' }}
                        <x-estado :estado="$trabajo->estado->value">{{ ucfirst(str_replace('_', ' ', $trabajo->estado->value)) }}</x-estado>
                    </p>
                @endif
            </div>

            @if ($comprobante?->envio_cola_error)
                <p role="alert" class="text-sm text-amber-800 dark:text-amber-200">{{ $comprobante->envio_cola_error }}</p>
            @endif
            @if ($proceso?->error)
                <div role="alert" class="cobro-resultado-panel rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100">
                    @if ($ticketAlternativo && $proceso->finalizado_at)
                        <p class="font-semibold">El cobro se completó. Revisa si salió el ticket.</p>
                        <p class="mt-1">Si el papel no salió, puedes imprimirlo desde la vista del ticket.</p>
                    @else
                        <p>{{ $proceso->error }}</p>
                    @endif
                </div>
            @endif
        </div>

        <footer class="flex flex-wrap gap-2 border-t border-zinc-200 px-5 py-4 sm:px-6 dark:border-zinc-700">
            <flux:button class="cobro-resultado-panel" variant="primary" color="green" href="{{ route('pos.index') }}" icon="squares-2x2">Volver a mesas</flux:button>
            <flux:button class="cobro-resultado-panel" variant="filled" color="blue" href="{{ route('ventas.cobro', $cobro) }}" icon="eye">Ver detalle en Ventas</flux:button>
            @if ($trabajo)
                @can('impresion.tickets')
                    <flux:button class="cobro-resultado-panel" variant="filled" color="amber"
                        href="{{ $comprobante ? route('comprobantes.imprimir', $comprobante) : route('ventas.imprimir-cobro', $cobro) }}"
                        icon="printer">Ver impresión / solicitar copia</flux:button>
                @endcan
            @endif
            @if (!$pagada && !in_array($pedido->estado->value, ['cerrado', 'anulado'], true))
                <flux:button class="cobro-resultado-panel" href="{{ route('pos.cobrar', $pedido) }}">Cobrar otro grupo</flux:button>
            @endif
            @if (!in_array($pedido->estado->value, ['cerrado', 'anulado'], true))
                <flux:button class="cobro-resultado-panel" href="{{ route('pos.pedido', $pedido) }}">{{ $pagada ? 'Volver al pedido / liberar mesa' : 'Volver al pedido' }}</flux:button>
            @endif
            @if ($proceso && !$proceso->finalizado_at && $proceso->usuario_id === auth()->id())
                <flux:button class="cobro-resultado-panel" wire:click="reintentarProceso" wire:loading.attr="disabled">Reintentar proceso sin volver a cobrar</flux:button>
            @endif
            @if ($proceso && $proceso->documento !== 'interno' && !$comprobante)
                @can('comprobantes.emitir')
                    <flux:button class="cobro-resultado-panel" href="{{ route('comprobantes.emitir', ['cobro' => $cobro->id, 'documento' => $proceso->documento]) }}">Revisar emisión pendiente</flux:button>
                @endcan
            @endif
        </footer>
    </section>

    @if ($ticketAlternativo)
        <aside class="cobro-resultado-panel overflow-hidden rounded-xl border border-zinc-200 bg-white shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
                <flux:heading level="2">Vista del ticket</flux:heading>
            </div>
            <iframe wire:key="ticket-navegador-{{ $trabajo->id }}"
                src="{{ route('ventas.ticket-navegador', ['trabajo' => $trabajo, 'auto' => 1]) }}" title="Ticket del cobro {{ $cobro->folio() }}"
                class="block h-[30rem] w-full border-0 bg-white"></iframe>
        </aside>
    @endif
</div>
