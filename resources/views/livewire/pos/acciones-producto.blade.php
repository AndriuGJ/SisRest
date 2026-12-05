<div>
    <flux:modal wire:model="showModal"
        :class="$modo === 'anular' ? 'w-[calc(100%-2rem)] max-w-lg rounded-lg! p-0!' : 'md:w-lg'">
        @if ($modo === 'anular')
            <header class="border-b border-slate-200 px-5 py-4 pr-16 dark:border-zinc-700">
                <flux:heading level="2" size="lg">Anular producto</flux:heading>
                <flux:text class="mt-1">{{ $detalle?->descripcion }}</flux:text>
            </header>

            <div class="space-y-5 px-5 py-6">
                @if ($errors->any())
                    <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $errors->first() }}</p>
                @endif

                <div class="space-y-2 rounded-lg border border-slate-200 bg-slate-50 p-3 dark:border-zinc-700 dark:bg-zinc-900">
                    <p id="cantidad-anulacion-{{ $pedidoId }}" class="text-sm font-medium">Cantidad a anular</p>
                    <div class="flex items-center gap-2" role="group" aria-labelledby="cantidad-anulacion-{{ $pedidoId }}">
                        <flux:button type="button" size="sm" variant="filled" color="rose" icon="minus" class="pedido-entrega-accion"
                            wire:click="disminuirCantidad" :disabled="(int) $cantidad <= 1" aria-label="Disminuir cantidad a anular" />
                        <output class="min-w-10 text-center font-semibold tabular-nums" aria-live="polite">{{ $cantidad }}</output>
                        <flux:button type="button" size="sm" variant="filled" color="blue" icon="plus" class="pedido-entrega-accion"
                            wire:click="aumentarCantidad" :disabled="(int) $cantidad >= $cantidadMaxima" aria-label="Aumentar cantidad a anular" />
                        <span class="ml-auto text-xs text-slate-600 dark:text-slate-300">Máximo: {{ $cantidadMaxima }}</span>
                    </div>
                </div>

                <x-pos.motivos-anulacion :motivos="$motivosAnulacion" />

                <p class="text-sm text-slate-600 dark:text-slate-300">
                    Solo puedes anular cantidades que aún no se hayan cobrado ni entregado.
                    Lo que todavía no se prepara libera su reserva. Lo que ya está en preparación puede registrarse como merma.
                </p>
            </div>

            <footer class="flex flex-wrap justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-zinc-700">
                <flux:modal.close><flux:button type="button" variant="ghost">Cancelar</flux:button></flux:modal.close>
                <flux:button type="button" variant="danger" icon="no-symbol" wire:click="review" wire:loading.attr="disabled"
                    :disabled="$cantidadMaxima < 1">Revisar anulación</flux:button>
            </footer>
        @else
            <div class="space-y-5">
                <div>
                    <flux:heading level="2" size="lg">Beneficio del producto</flux:heading>
                    <flux:text class="mt-1">{{ $detalle?->descripcion }}</flux:text>
                </div>
                @if ($errors->any())
                    <p role="alert" class="text-sm text-red-700">{{ $errors->first() }}</p>
                @endif

                <flux:select wire:model.live="accion" label="Acción del beneficio">
                    @can('descuentos.aplicar')
                        <option value="descuento">Aplicar descuento</option>
                    @endcan

                    @can('cortesias.aplicar')
                        <option value="cortesia">Autorizar cortesía</option>
                    @endcan

                    <option value="quitar">Retirar beneficio anterior</option>
                </flux:select>

                @if ($accion === 'descuento')
                    <div class="grid gap-3 sm:grid-cols-2">
                        <flux:select wire:model="tipo" label="Tipo de descuento">
                            <option value="porcentaje">Porcentaje</option>
                            <option value="soles">Soles</option>
                        </flux:select>

                        <flux:input wire:model="valor" inputmode="decimal" label="Valor del descuento" />
                    </div>
                    <p class="text-xs text-zinc-500">
                        En soles se indica el descuento total de esta
                        línea. Cubrir el importe completo exige permiso
                        de cortesía.
                    </p>
                @endif

                @if ($accion !== 'quitar')
                    <flux:select wire:model="motivoId" label="Motivo del beneficio">
                        <option value="">Seleccionar motivo</option>

                        @foreach ($motivos as $motivoOpcion)
                            <option value="{{ $motivoOpcion->id }}">
                                {{ $motivoOpcion->nombre }}
                            </option>
                        @endforeach
                    </flux:select>
                @endif

                <p class="text-sm text-zinc-500">
                    Los beneficios se aplican a las unidades vigentes
                    antes del cobro. No modifican existencias.
                </p>

                <flux:textarea wire:model="motivo" label="Detalle de la autorización" rows="3" maxlength="500" />

                <div class="flex justify-end gap-2">
                    <flux:button wire:click="$set('showModal', false)">
                        Cancelar
                    </flux:button>

                    <flux:button variant="primary" wire:click="review" wire:loading.attr="disabled">
                        Revisar y confirmar
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>

    <x-pos.confirmar-anulacion :resumen="$resumenAnulacion" confirmar="confirmOperation" />
</div>
