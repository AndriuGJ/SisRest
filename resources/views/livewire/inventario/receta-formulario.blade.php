<div class="mx-auto w-full max-w-6xl space-y-5">
    <form wire:submit="save" class="space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div><p class="mb-1 text-xs font-medium tracking-wide text-zinc-500">INVENTARIO · RECETA</p><h1 class="text-2xl font-semibold tracking-tight">{{ $producto->nombre }}</h1><p class="mt-1 text-sm text-zinc-500">Define los ingredientes para una cantidad de {{ $producto->articulo->unidadMedida->nombre }}. No se consumen existencias al guardar.</p></div>
            <div class="flex gap-2"><flux:button href="{{ route('productos.index') }}" wire:navigate>Cancelar</flux:button><flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled" wire:target="save">Guardar receta</flux:button></div>
        </header>
        <flux:error name="seguridad" /><flux:error name="productoId" />
        <section class="space-y-4 rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900">
            <div class="grid items-start gap-4 sm:grid-cols-[15rem_1fr]">
                <flux:input wire:model="rendimiento" label="Cantidad que rinde la receta" type="number" min="0.0001" step="0.0001" description:trailing="Ejemplo: ingredientes para 10 porciones." required />
                <flux:textarea wire:model="observaciones" label="Observaciones de la receta" badge="Opcional" rows="2" maxlength="2000" />
            </div>
            <flux:checkbox wire:model.live="activo" label="Receta activa" description="Permite utilizarla en nuevas preparaciones." />
        </section>
        <section class="rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <div class="border-b border-zinc-200 px-5 py-4 dark:border-zinc-700">
                <flux:heading level="2">Ingredientes</flux:heading>
            </div>

            <div class="space-y-3 p-5">
                <div class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-3 sm:grid-cols-[minmax(0,1fr)_auto_auto]">
                    <div class="relative">
                        <flux:input wire:model.live.debounce.200ms="buscarIngrediente" wire:keydown.enter.prevent
                            label="Buscar ingrediente" icon="magnifying-glass" placeholder="Nombre o código" autocomplete="off" />
                        @if (trim($buscarIngrediente) !== '' && $articuloEntradaId === null)
                            <ul class="absolute inset-x-0 top-full z-20 mt-1 max-h-64 overflow-y-auto rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                                @forelse ($resultados as $resultado)
                                    <li wire:key="resultado-receta-{{ $resultado->id }}">
                                        <button type="button" wire:click="seleccionarIngrediente({{ $resultado->id }})"
                                            class="flex w-full flex-wrap items-baseline gap-x-2 rounded-md px-3 py-2 text-left text-sm hover:bg-zinc-100 focus-visible:bg-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:bg-zinc-800">
                                            <span class="font-medium">{{ $resultado->nombre }}</span>
                                            <span class="text-xs text-zinc-500">{{ $resultado->codigo }} · {{ $resultado->unidadMedida->codigo }}{{ $resultado->activo ? '' : ' (inactivo)' }}</span>
                                        </button>
                                    </li>
                                @empty
                                    <li class="px-3 py-2 text-sm text-zinc-500">No se encontraron ingredientes.</li>
                                @endforelse
                            </ul>
                        @endif
                    </div>
                    <div class="space-y-2">
                        <label for="cantidad-ingrediente" class="block text-sm font-medium">
                            Cantidad{{ $articuloEntrada ? ' ('.$articuloEntrada->unidadMedida->codigo.')' : '' }}
                        </label>
                        <div class="flex h-10 items-center gap-1.5">
                            <flux:button type="button" size="sm" variant="filled" color="rose" icon="minus"
                                class="rounded-md" wire:click="cambiarCantidadEntrada(-1)"
                                wire:loading.attr="disabled" wire:target="cambiarCantidadEntrada"
                                :disabled="(float) $cantidadEntrada <= 1" aria-label="Disminuir cantidad" />
                            <input id="cantidad-ingrediente" wire:model.live.debounce.300ms="cantidadEntrada"
                                wire:keydown.enter.prevent="addIngredient" type="number" min="0.0001" step="0.0001" inputmode="decimal"
                                class="w-14 rounded-md border border-zinc-200 bg-transparent px-1 py-1.5 text-center text-sm tabular-nums [appearance:textfield] focus-visible:outline-2 focus-visible:outline-blue-500 sm:w-24 dark:border-zinc-700 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none" />
                            <flux:button type="button" size="sm" variant="filled" color="blue" icon="plus"
                                class="rounded-md" wire:click="cambiarCantidadEntrada(1)"
                                wire:loading.attr="disabled" wire:target="cambiarCantidadEntrada" aria-label="Aumentar cantidad" />
                        </div>
                    </div>
                    <div class="col-span-2 flex flex-wrap gap-2 sm:col-span-1">
                        <flux:button type="button" variant="primary" :icon="$ingredienteEditado ? 'check' : 'plus'"
                            wire:click="addIngredient" wire:loading.attr="disabled" wire:target="addIngredient">
                            {{ $ingredienteEditado ? 'Aplicar' : 'Agregar' }}
                        </flux:button>
                        @if ($entradaPendiente)
                            <flux:button type="button" variant="ghost" icon="x-mark" wire:click="limpiarEntrada" aria-label="Limpiar captura" />
                        @endif
                    </div>
                </div>
                <flux:error name="articuloEntradaId" />
                <flux:error name="cantidadEntrada" />
                <flux:error name="ingredientes" />
            </div>

            <div class="overflow-x-auto border-t border-zinc-200 dark:border-zinc-700">
                <table class="w-full min-w-md text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600 dark:bg-zinc-800/50 dark:text-zinc-300">
                        <tr>
                            <th scope="col" class="px-5 py-3">Ingrediente</th>
                            <th scope="col" class="px-4 py-3">Unidad</th>
                            <th scope="col" class="px-4 py-3 text-right">Cantidad</th>
                            <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @forelse ($ingredientes as $clave => $fila)
                            @php($articulo = $articulos->get((int) $fila['articuloId']))
                            <tr wire:key="ingrediente-{{ $clave }}">
                                <td class="px-5 py-3 font-medium">
                                    {{ $articulo?->nombre ?? 'Ingrediente no disponible' }}
                                    @if ($articulo && !$articulo->activo)
                                        <span class="text-xs text-zinc-500">(inactivo)</span>
                                    @endif
                                    <flux:error name="ingredientes.{{ $clave }}.articuloId" />
                                </td>
                                <td class="px-4 py-3">{{ $articulo?->unidadMedida->nombre ?? '—' }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">
                                    {{ \App\Support\Cantidad::mostrar($fila['cantidad']) }}
                                    <flux:error name="ingredientes.{{ $clave }}.cantidad" />
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex justify-end gap-1">
                                        <flux:button type="button" size="sm" variant="ghost" icon="pencil-square"
                                            wire:click="editarIngrediente(@js((string) $clave))" aria-label="Editar {{ $articulo?->nombre ?? 'ingrediente' }}" />
                                        <flux:button type="button" size="sm" variant="ghost" icon="trash"
                                            wire:click="removeIngredient(@js((string) $clave))" aria-label="Quitar {{ $articulo?->nombre ?? 'ingrediente' }}" />
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-6 text-center text-zinc-500">Agrega al menos un ingrediente.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <p class="text-xs text-zinc-500">Puedes utilizar un preparado existente como ingrediente. Se consumirá su existencia preparada; no volverán a descontarse sus ingredientes. No se permiten dependencias circulares.</p>
    </form>
</div>
