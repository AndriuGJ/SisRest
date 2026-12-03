<div class="w-full min-w-0 space-y-5">
    <header class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">Registrar devolución</flux:heading>
            <flux:text class="mt-1">{{ $cobro->folio() }} · {{ $cobro->grupo_pagador ?? $cobro->cliente_nombre ?? 'Sin grupo' }}</flux:text>
        </div>
        @can('cobros.crear')
            <flux:button variant="filled" color="blue" icon="arrow-left"
                href="{{ route($desdeVentas ? 'ventas.cobro' : 'pos.cobro', $cobro) }}" wire:navigate>Volver al cobro</flux:button>
        @else
            <flux:button variant="filled" color="blue" icon="arrow-left"
                href="{{ route($desdeVentas ? 'ventas.cobros' : 'pos.cobros') }}" wire:navigate>Volver a cobros</flux:button>
        @endcan
    </header>

    <dl class="grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <dt class="text-sm text-zinc-600 dark:text-zinc-300">Cobro original</dt>
            <dd class="mt-1 text-xl font-semibold tabular-nums">S/ {{ $cobro->total }}</dd>
        </div>
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-950 dark:border-rose-800 dark:bg-rose-950/50 dark:text-rose-100">
            <dt class="text-sm">Ya devuelto</dt>
            <dd class="mt-1 text-xl font-semibold tabular-nums">S/ {{ $saldo['devuelto'] }}</dd>
        </div>
        <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-amber-950 dark:border-amber-800 dark:bg-amber-950/50 dark:text-amber-100">
            <dt class="text-sm">Pendiente de devolver</dt>
            <dd class="mt-1 text-xl font-semibold tabular-nums">S/ {{ $saldo['disponible'] }}</dd>
        </div>
    </dl>
    @if($historial->isNotEmpty())<div class="rounded-lg border border-zinc-200 p-4 text-sm dark:border-zinc-700"><flux:heading level="2">Devoluciones anteriores</flux:heading>@foreach($historial as $devolucion)<p class="mt-2"><a class="underline" href="{{ route($desdeVentas ? 'ventas.devolucion' : 'pos.devolucion',$devolucion) }}" wire:navigate>{{ $devolucion->folio() }}</a> · S/ {{ $devolucion->total }} · Ver registro y resolver productos</p>@endforeach</div>@endif
    @if($errors->any())<div role="alert" class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800 dark:bg-red-950 dark:text-red-200">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <form wire:submit="review" class="space-y-5">
        <div class="grid items-start gap-5 xl:grid-cols-2">
        <div class="rounded-lg border border-zinc-200 dark:border-zinc-700"><div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 p-4 dark:border-zinc-700"><flux:heading level="2">Productos del cobro</flux:heading><flux:button type="button" size="sm" variant="filled" color="rose" icon="check-circle" wire:click="selectRemaining">Seleccionar todo lo pendiente</flux:button></div><div class="divide-y divide-zinc-200 px-4 dark:divide-zinc-700">
            @foreach($saldo['lineas'] as $linea)<div class="grid items-center gap-3 py-3 sm:grid-cols-[1fr_9rem_7rem]" wire:key="refund-line-{{ $linea['id'] }}"><div class="text-sm"><p class="font-medium">{{ $linea['descripcion'] }}</p><p class="mt-1 text-xs text-zinc-500">Cobrado: {{ \App\Support\Cantidad::mostrar($linea['cantidad']) }} · devuelto: {{ \App\Support\Cantidad::mostrar($linea['devuelta']) }} · disponible: {{ \App\Support\Cantidad::mostrar($linea['disponible']) }}</p><p class="text-xs text-zinc-500">Neto restante: S/ {{ $linea['importe'] }}</p></div><flux:input type="number" min="0" step="1" :max="\App\Support\Cantidad::mostrar($linea['disponible'])" wire:model.live.debounce.300ms="cantidades.{{ $linea['id'] }}" :label="'Devolver '.$linea['descripcion']" :disabled="bccomp($linea['disponible'],'0',4)<=0"/><p class="text-right text-sm font-semibold">S/ {{ $importes[$linea['id']] }}</p></div>@endforeach
        </div>@if(bccomp($saldo['envio'],'0',2)>0)<div class="border-t border-zinc-200 p-4 dark:border-zinc-700"><flux:checkbox wire:model.live="incluirEnvio" :label="'Devolver cargo de envío: S/ '.$saldo['envio']"/></div>@endif</div>
        <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700"><flux:heading level="2">Dinero reintegrado al cliente</flux:heading><p class="mt-1 text-xs text-zinc-500">Se devuelve por los medios originales, hasta el importe aplicado que aún no fue devuelto. El sistema registra la operación; realiza la transferencia o entrega del dinero por el medio indicado.</p><div class="mt-4 space-y-4">@forelse($saldo['pagos'] as $pago)<div class="grid items-end gap-3 sm:grid-cols-[1fr_9rem_1fr]" wire:key="refund-pay-{{ $pago['id'] }}"><div class="text-sm"><p class="font-medium">{{ $pago['nombre'] }} · pago #{{ $pago['id'] }}</p><p class="text-xs text-zinc-500">Máximo S/ {{ $pago['disponible'] }} · {{ $pago['efectivo'] ? 'Sale de la caja física actual' : 'Sin movimiento de efectivo' }}</p></div><flux:input type="number" min="0" step="0.01" :max="$pago['disponible']" wire:model="pagos.p-{{ $pago['id'] }}.monto" :label="'Importe '.$pago['nombre']"/><flux:input wire:model="pagos.p-{{ $pago['id'] }}.referencia" maxlength="150" :label="'Referencia '.$pago['nombre'].($pago['requiereReferencia'] ? ' (obligatoria)' : ' (opcional)')"/></div>@empty<p class="text-sm text-zinc-500">Este cobro no recibió dinero. Sus productos de importe cero se resuelven sin crear pagos.</p>@endforelse</div></div>
        </div>
        <div class="grid gap-4 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700 sm:grid-cols-2"><flux:select wire:model="turnoId" label="Caja abierta que registra la devolución"><option value="">Seleccionar caja</option>@foreach($turnos as $turno)<option value="{{ $turno->id }}">{{ $turno->caja_nombre ?? $turno->caja->nombre }} · turno {{ $turno->id }}</option>@endforeach</flux:select><flux:textarea wire:model="motivo" label="Motivo de la devolución" rows="2" maxlength="500"/></div>
        @if($turnos->isEmpty())<p class="text-sm text-amber-700">Abre una caja autorizada para registrar la devolución.</p>@endif
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 dark:border-rose-800 dark:bg-rose-950/40"><p class="text-lg font-semibold tabular-nums text-rose-950 dark:text-rose-100" data-refund-total>Total a devolver: S/ {{ $total }}</p><flux:button type="submit" variant="primary" color="rose" icon="receipt-refund" :disabled="$turnos->isEmpty()" wire:loading.attr="disabled">Revisar devolución</flux:button></div>
        <p class="text-xs text-zinc-500">Los importes incluyen los descuentos originales. Esta acción no cambia el inventario ni emite o modifica comprobantes tributarios. El destino de los productos se registra después.</p>
    </form>
</div>
