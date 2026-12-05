<div class="space-y-3">
    @foreach(($confirmadosVista ?? $pedido->detalles->whereNull('detalle_padre_id')->filter(fn($d) => $d->estado->value !== 'borrador')) as $detalle)
        <div wire:key="confirmado-{{ $detalle->id }}"
            class="pedido-entrega-tarjeta space-y-4 rounded-lg border border-zinc-200 bg-white p-4 text-sm shadow-sm dark:border-zinc-700 dark:bg-zinc-900">
            <div class="space-y-2">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                    <p class="font-semibold text-zinc-900 dark:text-zinc-100">{{ $detalle->descripcion }} × {{ \App\Support\Cantidad::mostrar($detalle->cantidad) }}</p>
                    <p class="whitespace-nowrap text-xs tabular-nums text-zinc-600 dark:text-zinc-300">S/ {{ $detalle->precio_unitario }} por unidad</p>
                </div>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1.5 text-xs text-zinc-600 dark:text-zinc-300">
                    <flux:badge size="sm" :color="$detalle->estado->value === 'confirmado' ? 'green' : 'zinc'" class="pedido-entrega-estado">
                        {{ ucfirst($detalle->estado->value) }}
                    </flux:badge>
                    @if ($detalle->estado->value === 'confirmado' && $detalle->hijos->isEmpty())
                        <span>Pendientes: <strong class="tabular-nums">{{ \App\Support\Cantidad::mostrar($progreso[$detalle->id]['entregable'] ?? '0') }}</strong></span>
                        <span>Entregados: <strong class="tabular-nums">{{ \App\Support\Cantidad::mostrar($detalle->cantidad_entregada) }}</strong></span>
                    @endif
                </div>
                @if ($detalle->nota)
                    <p class="text-xs text-zinc-600 dark:text-zinc-300">{{ $detalle->nota }}</p>
                @endif
            </div>
            @if(bccomp($detalle->cantidad_anulada, '0', 4) > 0)<p class="text-xs text-red-700 dark:text-red-300">Anulados: {{ \App\Support\Cantidad::mostrar($detalle->cantidad_anulada) }}. Vigentes: {{ \App\Support\Cantidad::mostrar($detalle->cantidadVigente()) }}.</p>@endif
            @if(bccomp($detalle->cantidad_cancelada_pagada,'0',4)>0)<p class="text-xs text-amber-700 dark:text-amber-300">Pagados con entrega cancelada: {{ \App\Support\Cantidad::mostrar($detalle->cantidad_cancelada_pagada) }}</p>@endif
            @if(bccomp($detalle->cantidad_devuelta,'0',4)>0)<p class="text-xs text-amber-700 dark:text-amber-300">Retornos físicos: {{ \App\Support\Cantidad::mostrar($detalle->cantidad_devuelta) }}</p>@endif
            @if($detalle->beneficio_autorizado_at)<div class="rounded bg-zinc-50 p-2 text-xs dark:bg-zinc-900"><p class="font-medium">{{ $detalle->es_cortesia ? 'Cortesía autorizada' : 'Descuento autorizado' }} · S/ {{ $detalle->descuento_importe }} en esta línea</p><p class="mt-1">{{ $detalle->beneficio_motivo_nombre }} · {{ $detalle->beneficio_autorizado_nombre }}</p><p class="mt-1 text-zinc-500">{{ $detalle->beneficio_motivo_texto }}</p></div>@endif
            @if($detalle->estado->value === 'confirmado')
                @if($detalle->hijos->isNotEmpty())<p class="text-xs text-zinc-500">Combos completos entregados: {{ \App\Support\Cantidad::mostrar($detalle->cantidad_entregada) }}</p>@endif
                @foreach($detalle->hijos->isNotEmpty() ? $detalle->hijos : collect([$detalle]) as $hoja)
                    @php($avance = $progreso[$hoja->id] ?? ['lista' => '0', 'iniciada' => '0', 'entregable' => '0'])
                    <div wire:key="entrega-{{ $hoja->id }}" class="space-y-2 {{ $detalle->hijos->isNotEmpty() ? 'border-l-2 border-zinc-200 pl-3 dark:border-zinc-700' : '' }}">
                        @if ($detalle->hijos->isNotEmpty())
                            <p class="font-medium">{{ $hoja->descripcion }} × {{ \App\Support\Cantidad::mostrar($hoja->cantidad) }}</p>
                            <p class="text-xs text-zinc-600 dark:text-zinc-300">
                                Pendientes: <strong class="tabular-nums">{{ \App\Support\Cantidad::mostrar($avance['entregable']) }}</strong>
                                · Entregados: <strong class="tabular-nums">{{ \App\Support\Cantidad::mostrar($hoja->cantidad_entregada) }}</strong>
                            </p>
                        @endif
                        @if(!in_array($pedido->estado->value, ['cerrado','anulado'], true) && bccomp($avance['entregable'], '0', 4) > 0)
                            @can('entregas.confirmar')
                                <div wire:key="selector-entrega-{{ $hoja->id }}-{{ $avance['entregable'] }}"
                                    x-data="{ maximo: @js((float) $avance['entregable']), cantidad: Math.min(1, @js((float) $avance['entregable'])) }"
                                    class="space-y-1.5">
                                    <p class="text-sm font-medium" id="cantidad-entrega-{{ $hoja->id }}">Cantidad a entregar</p>
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <div class="flex items-center gap-2" role="group" aria-labelledby="cantidad-entrega-{{ $hoja->id }}">
                                            <flux:button type="button" size="sm" variant="filled" color="rose" class="pedido-entrega-accion"
                                                icon="minus" aria-label="Disminuir cantidad a entregar"
                                                x-bind:disabled="cantidad &lt;= Math.min(1, maximo)" x-on:click="cantidad = Math.max(1, cantidad - 1)" />
                                            <output class="min-w-10 text-center font-semibold tabular-nums" aria-live="polite"
                                                x-text="cantidad">{{ \App\Support\Cantidad::mostrar(bccomp($avance['entregable'], '1', 4) < 0 ? $avance['entregable'] : '1') }}</output>
                                            <flux:button type="button" size="sm" variant="filled" color="blue" class="pedido-entrega-accion"
                                                icon="plus" aria-label="Aumentar cantidad a entregar"
                                                x-bind:disabled="cantidad >= maximo" x-on:click="cantidad = Math.min(maximo, cantidad + 1)" />
                                        </div>
                                        <flux:button type="button" size="sm" variant="filled" color="green" class="pedido-entrega-accion"
                                            icon:trailing="chevron-right" aria-label="Entregar {{ $hoja->descripcion }}"
                                            wire:loading.attr="disabled" wire:target="requestDelivery"
                                            x-on:click="$wire.$set('cantidadesEntrega.{{ $hoja->id }}', cantidad.toFixed(4), false); $wire.requestDelivery({{ $hoja->id }})">Entregar</flux:button>
                                    </div>
                                    @error('cantidadesEntrega.'.$hoja->id)
                                        <p role="alert" class="text-xs text-red-700 dark:text-red-300">{{ $message }}</p>
                                    @enderror
                                </div>
                            @endcan
                        @endif
                    </div>
                @endforeach
                @if(!in_array($pedido->estado->value, ['cerrado','anulado'], true) && bccomp(bcsub($detalle->cantidad,$detalle->cantidad_anulada,4), '0', 4) > 0)
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                        @if(bccomp($detalle->cantidad_cobrada,'0',4) === 0)@canany(['descuentos.aplicar','cortesias.aplicar'])<flux:button type="button" size="sm" variant="filled" color="amber" class="pedido-entrega-accion" icon="percent-badge" wire:click="openBenefit({{ $detalle->id }})">Descuento / cortesía</flux:button>@endcanany @endif
                        @if(bccomp(bcsub(bcsub($detalle->cantidad,$detalle->cantidad_anulada,4), bccomp($detalle->cantidad_cobrada,$detalle->cantidad_entregada,4)>0?$detalle->cantidad_cobrada:$detalle->cantidad_entregada,4),'0',4)>0)@can('pedidos.anular_enviados')<flux:button type="button" size="sm" variant="filled" color="red" class="pedido-entrega-accion" icon="no-symbol" wire:click="openCancel({{ $detalle->id }})">Anular producto</flux:button>@endcan @endif
                    </div>
                @endif
            @endif
        </div>
    @endforeach
</div>
