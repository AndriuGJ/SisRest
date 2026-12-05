<div class="w-full min-w-0 space-y-6">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">Cobro registrado</flux:heading>
            <flux:text class="mt-1">{{ $cobro->folio() }} · {{ $cobro->cobrado_at?->format('d/m/Y H:i') }}</flux:text>
        </div>
        <flux:button variant="filled" color="blue" icon="arrow-left"
            href="{{ route($desdeVentas ? 'ventas.cobros' : 'pos.cobros') }}" wire:navigate>Volver a cobros</flux:button>
    </header>

    <section class="overflow-hidden rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="grid gap-5 p-5 sm:grid-cols-2 xl:grid-cols-[1fr_1fr_auto]">
            <div>
                <p class="text-xs font-medium text-zinc-500">Grupo o pagador</p>
                <p class="mt-1 font-semibold">{{ $cobro->grupo_pagador ?? 'Sin nombre de grupo' }}</p>
                @if ($cobro->cliente_nombre)
                    <p class="mt-1 text-sm">{{ $cobro->cliente_nombre }}</p>
                    <p class="text-xs text-zinc-500">{{ $cobro->cliente_tipo_documento }} {{ $cobro->cliente_numero_documento }}</p>
                @endif
            </div>
            <div>
                <p class="text-xs font-medium text-zinc-500">Caja y turno</p>
                <p class="mt-1 font-semibold">{{ $cobro->caja_nombre ?? $cobro->turnoCaja->caja->nombre }} · turno {{ $cobro->turno_caja_id }}</p>
                <p class="mt-1 text-sm text-zinc-500">{{ $cobro->cajero_nombre ?? $cobro->usuario->name }}</p>
            </div>
            <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 dark:border-emerald-800 dark:bg-emerald-950/50">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-sm text-emerald-800 dark:text-emerald-200">Total cobrado</p>
                    <x-estado :estado="$cobro->estado->value">{{ ucfirst($cobro->estado->value) }}</x-estado>
                </div>
                <p class="mt-1 text-2xl font-semibold tabular-nums text-emerald-950 dark:text-emerald-100">S/ {{ $cobro->total }}</p>
            </div>
        </div>

        <div class="flex flex-wrap gap-2 border-t border-zinc-200 bg-zinc-50 px-5 py-4 dark:border-zinc-700 dark:bg-zinc-800/50">
            @can('impresion.tickets')
                <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="amber" icon="printer"
                    href="{{ route($desdeVentas ? 'ventas.imprimir-cobro' : 'pos.imprimir-cobro', $cobro) }}" wire:navigate>Imprimir ticket</flux:button>
            @endcan
            @can('devoluciones.crear')
                <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="rose" icon="receipt-refund"
                    href="{{ route($desdeVentas ? 'ventas.devolver' : 'pos.devolver', $cobro) }}" wire:navigate>Devolver productos / pago</flux:button>
            @endcan
            @can('comprobantes.ver')
                @if ($cobro->comprobante)
                    <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="indigo" icon="document-text"
                        href="{{ route('comprobantes.ver', $cobro->comprobante) }}" wire:navigate>Ver comprobante</flux:button>
                @else
                    @can('comprobantes.emitir')
                        <flux:button class="border border-[color:var(--color-button-border)]" variant="filled" color="indigo" icon="document-plus"
                            href="{{ route('comprobantes.emitir', $cobro) }}" wire:navigate>Emitir boleta / factura</flux:button>
                    @endcan
                @endif
            @endcan
            <flux:button variant="filled" color="emerald" icon="banknotes" href="{{ route('pos.cobrar', $cobro->pedido) }}" wire:navigate>Cobrar otro grupo</flux:button>
            <flux:button variant="filled" color="blue" href="{{ route('pos.pedido', $cobro->pedido) }}" wire:navigate>Volver al pedido</flux:button>
            @if ($tieneProceso)
                <flux:button variant="ghost" color="violet" href="{{ route('pos.cobrar', ['pedido' => $cobro->pedido_id, 'cobro' => $cobro->id]) }}"
                    wire:navigate>Ver resultado / proceso pendiente</flux:button>
            @endif
        </div>
    </section>

    <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-700"><div class="border-b border-zinc-200 bg-zinc-50 p-4 dark:bg-zinc-800/50 dark:border-zinc-700"><flux:heading level="2">Productos liquidados</flux:heading></div><div class="divide-y divide-zinc-200 px-4 dark:divide-zinc-700">@forelse($cobro->detalles as $detalle)<div class="flex justify-between gap-3 py-3 text-sm"><div><p class="font-medium">{{ $detalle->descripcion }}</p><p class="mt-1 text-xs text-zinc-500">{{ \App\Support\Cantidad::mostrar($detalle->cantidad) }} × S/ {{ $detalle->precio_unitario }}</p>@if(bccomp($detalle->descuento,'0',2)>0)<p class="mt-1 text-xs text-green-700 dark:text-green-400">{{ $detalle->es_cortesia ? 'Cortesía' : 'Descuento' }}: −S/ {{ $detalle->descuento }}</p>@endif @if($detalle->beneficio_resumen)<p class="mt-1 text-xs text-zinc-500">{{ $detalle->beneficio_resumen['motivo'] ?? '' }} · {{ $detalle->beneficio_resumen['autorizado_nombre'] ?? '' }}</p><p class="text-xs text-zinc-500">{{ $detalle->beneficio_resumen['detalle'] ?? '' }}</p>@endif</div><strong class="whitespace-nowrap">S/ {{ $detalle->total }}</strong></div>@empty<p class="py-4 text-sm text-zinc-500">Este cobro corresponde únicamente al envío.</p>@endforelse</div><dl class="space-y-2 border-t border-zinc-200 p-4 text-sm dark:border-zinc-700"><div class="flex justify-between"><dt>Productos</dt><dd>S/ {{ $cobro->subtotal }}</dd></div><div class="flex justify-between"><dt>Descuentos / cortesías por producto</dt><dd>− S/ {{ $cobro->descuento_productos }}</dd></div><div class="flex justify-between"><dt>Descuento general</dt><dd>− S/ {{ $cobro->descuento_general }}</dd></div><div class="flex justify-between"><dt>Envío</dt><dd>S/ {{ $cobro->cargo_envio }}</dd></div><div class="flex justify-between text-lg font-semibold"><dt>Total cobrado</dt><dd>S/ {{ $cobro->total }}</dd></div></dl></div>
        <div class="space-y-5">
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"><flux:heading level="2">Pagos recibidos</flux:heading><div class="mt-3 divide-y divide-zinc-200 dark:divide-zinc-700">@forelse($cobro->pagos as $pago)<div class="space-y-2 py-3 text-sm"><div class="flex justify-between gap-3"><p class="font-medium">{{ $pago->medio_pago_nombre ?? $pago->medioPago->nombre }}</p><strong>S/ {{ $pago->monto }}</strong></div>@if($pago->afecta_efectivo ?? $pago->medioPago->afecta_efectivo)<p class="text-xs text-zinc-500">Recibido: S/ {{ $pago->monto_entregado }} · Vuelto: S/ {{ $pago->vuelto }}</p>@endif @if($pago->referencia)<p class="text-xs text-zinc-500">Referencia: {{ $pago->referencia }}</p>@endif</div>@empty<p class="py-3 text-sm text-zinc-500">Sin pagos: los productos seleccionados tienen importe cero.</p>@endforelse</div><p class="mt-3 text-xs text-zinc-500">Solo el importe aplicado en efectivo genera ingreso a caja. Los digitales se muestran en el resumen por medio.</p></div>
            <section class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700">
                <flux:heading level="2">Devoluciones</flux:heading>
                <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                    <div><dt class="text-xs text-zinc-500">Devuelto</dt><dd class="mt-1 font-semibold tabular-nums">S/ {{ $devuelto }}</dd></div>
                    <div><dt class="text-xs text-zinc-500">Pendiente de devolver</dt><dd class="mt-1 font-semibold tabular-nums">S/ {{ bcsub($cobro->total, $devuelto, 2) }}</dd></div>
                </dl>
                @can('devoluciones.crear')
                    @foreach ($historialDevoluciones as $devolucion)
                        <div wire:key="devolucion-cobro-{{ $devolucion->id }}" class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200 pt-3 text-sm dark:border-zinc-700">
                            <a class="font-medium text-blue-700 underline-offset-4 hover:underline dark:text-blue-300"
                                href="{{ route($desdeVentas ? 'ventas.devolucion' : 'pos.devolucion', $devolucion) }}" wire:navigate>{{ $devolucion->folio() }}</a>
                            <span>S/ {{ $devolucion->total }} · {{ ucfirst($devolucion->estado->value) }}</span>
                        </div>
                    @endforeach
                @endcan
            </section>
        </div>
    </div>
    @if($cobro->beneficio_motivo_nombre)<p class="text-sm text-zinc-500">Descuento general autorizado por {{ $cobro->beneficio_autorizado_nombre }} · {{ $cobro->beneficio_motivo_nombre }}. {{ $cobro->beneficio_motivo_texto }}</p>@endif
    <p class="text-sm text-zinc-500">Registro interno de cobro. La emisión y el envío a SUNAT se gestionan por separado.</p>
</div>
