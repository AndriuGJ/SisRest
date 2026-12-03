<div class="mx-auto w-full max-w-7xl space-y-6">
    <form wire:submit="save" class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-4"><div><p class="text-xs uppercase tracking-wide text-zinc-500">Compras</p><flux:heading size="xl" level="1">{{ $compraId ? 'Editar borrador' : 'Nueva compra' }}</flux:heading><flux:text class="mt-1">Registra insumos o productos de reventa que ya recibiste.</flux:text></div><div class="flex gap-2"><flux:button href="{{ $compraId ? route('compras.ver', $compraId) : route('compras.index') }}" wire:navigate>Cancelar</flux:button><flux:button type="submit" variant="primary" icon="check" wire:loading.attr="disabled">Guardar borrador</flux:button></div></div>
        @if($errors->any())<div role="alert" class="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-700 dark:border-red-800 dark:bg-red-950 dark:text-red-200">{{ $errors->first() }}</div>@endif
        <div class="grid gap-4 rounded-lg border border-zinc-200 p-5 md:grid-cols-3 dark:border-zinc-700">
            <flux:select wire:model.live="proveedorId" label="Proveedor"><option value="">Seleccionar proveedor</option>@foreach($proveedores as $proveedor)<option value="{{ $proveedor->id }}">{{ $proveedor->nombre }}{{ $proveedor->activo ? '' : ' (inactivo)' }}</option>@endforeach</flux:select>
            <flux:input wire:model="fecha" type="date" label="Fecha de compra" />
            <flux:select wire:model.live="condicion" label="Condición de pago"><option value="contado">Contado</option><option value="credito">Crédito</option></flux:select>
            <flux:select wire:model="tipoId" label="Documento recibido">@foreach($tipos as $tipo)<option value="{{ $tipo->id }}">{{ $tipo->nombre }}</option>@endforeach</flux:select><flux:input wire:model="serie" label="Serie" maxlength="10" /><flux:input wire:model="numero" label="Número" maxlength="30" />
            @if($condicion === 'credito')<flux:input wire:model="vencimiento" type="date" label="Fecha de vencimiento" />@endif
        </div>
        <section class="rounded-lg border border-zinc-200 dark:border-zinc-700">
            <div class="border-b border-zinc-200 px-5 py-4 dark:border-zinc-700">
                <flux:heading level="2">Artículos recibidos</flux:heading>
            </div>

            <div class="space-y-3 p-5">
                <div class="grid items-end gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_minmax(0,1.4fr)_minmax(0,0.7fr)_minmax(0,1fr)_auto]">
                    <div class="relative">
                        <flux:input wire:model.live.debounce.200ms="buscarArticulo" wire:keydown.enter.prevent
                            label="Buscar artículo" icon="magnifying-glass" placeholder="Nombre o código" autocomplete="off" />
                        @if (trim($buscarArticulo) !== '' && $entrada['articuloId'] === '')
                            <ul class="absolute inset-x-0 top-full z-20 mt-1 max-h-64 overflow-y-auto rounded-lg border border-zinc-200 bg-white p-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-900">
                                @forelse ($resultados as $resultado)
                                    <li wire:key="resultado-compra-{{ $resultado->id }}">
                                        <button type="button" wire:click="seleccionarArticulo({{ $resultado->id }})"
                                            class="flex w-full flex-wrap items-baseline gap-x-2 rounded-md px-3 py-2 text-left text-sm hover:bg-zinc-100 focus-visible:bg-zinc-100 dark:hover:bg-zinc-800 dark:focus-visible:bg-zinc-800">
                                            <span class="font-medium">{{ $resultado->nombre }}</span>
                                            <span class="text-xs text-zinc-500">{{ $resultado->codigo }}</span>
                                        </button>
                                    </li>
                                @empty
                                    <li class="px-3 py-2 text-sm text-zinc-500">No se encontraron artículos.</li>
                                @endforelse
                            </ul>
                        @endif
                    </div>
                    <flux:select wire:key="presentaciones-compra-{{ $articuloEntrada?->id ?? 'sin-articulo' }}"
                        wire:model.live="entrada.presentacionId" label="Presentación" :disabled="!$articuloEntrada">
                        <option value="">{{ $articuloEntrada?->unidadMedida->nombre ?? 'Unidad de inventario' }}</option>
                        @foreach ($articuloEntrada?->presentaciones ?? [] as $opcion)
                            <option value="{{ $opcion->id }}" @disabled(!$opcion->activo)>{{ $opcion->nombre }}{{ $opcion->activo ? '' : ' (inactiva)' }}</option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="entrada.cantidad" label="Cantidad" inputmode="decimal" />
                    <flux:input wire:model="entrada.costo" label="Precio por presentación (S/)" inputmode="decimal" />
                    <div class="flex flex-wrap gap-2 sm:col-span-2 xl:col-span-1">
                        <flux:button type="button" icon="percent-badge" wire:click="$toggle('mostrarAjustes')"
                            aria-label="Descuento e impuesto incluido" title="Descuento e impuesto incluido" :aria-expanded="$mostrarAjustes ? 'true' : 'false'" />
                        <flux:button type="button" variant="primary" icon="{{ $filaEditada ? 'check' : 'plus' }}"
                            wire:click="agregarArticulo" wire:loading.attr="disabled" wire:target="agregarArticulo">
                            {{ $filaEditada ? 'Aplicar' : 'Agregar' }}
                        </flux:button>
                        @if ($entradaPendiente)
                            <flux:button type="button" variant="ghost" icon="x-mark" wire:click="limpiarEntrada" aria-label="Limpiar línea" />
                        @endif
                    </div>
                </div>
                @if ($articuloEntrada)
                    @php($presentacionEntrada = $articuloEntrada->presentaciones->firstWhere('id', (int) $entrada['presentacionId']))
                    <p class="text-xs text-zinc-500">
                        1 {{ $presentacionEntrada?->nombre ?? $articuloEntrada->unidadMedida->nombre }} =
                        {{ \App\Support\Cantidad::mostrar($presentacionEntrada?->factor_conversion ?? '1') }} {{ $articuloEntrada->unidadMedida->codigo }}
                    </p>
                @endif
                @if ($mostrarAjustes)
                    <div class="grid gap-3 rounded-lg bg-zinc-50 p-3 sm:max-w-xl sm:grid-cols-2 dark:bg-zinc-800/50">
                        <flux:input wire:model="entrada.descuento" label="Descuento de esta línea (S/)" inputmode="decimal" />
                        <flux:input wire:model="entrada.impuestos" label="Impuesto ya incluido (S/)" inputmode="decimal" />
                    </div>
                @endif
            </div>

            <div class="overflow-x-auto border-t border-zinc-200 dark:border-zinc-700">
                <table class="w-full min-w-lg text-left text-sm">
                    <thead class="bg-zinc-50 text-xs text-zinc-600 dark:bg-zinc-800/50 dark:text-zinc-300">
                        <tr>
                            <th scope="col" class="px-5 py-3">Artículo</th>
                            <th scope="col" class="px-4 py-3">Presentación</th>
                            <th scope="col" class="px-4 py-3 text-right">Cantidad</th>
                            <th scope="col" class="px-4 py-3 text-right">Precio unitario</th>
                            <th scope="col" class="px-5 py-3 text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @forelse ($filas as $clave => $fila)
                            @php($articulo = $articulos->get((int) $fila['articuloId']))
                            @php($presentacion = $articulo?->presentaciones->firstWhere('id', (int) $fila['presentacionId']))
                            <tr wire:key="compra-fila-{{ $clave }}">
                                <td class="px-5 py-3 font-medium">{{ $articulo?->nombre ?? 'Artículo no disponible' }}</td>
                                <td class="px-4 py-3">{{ $presentacion?->nombre ?? $articulo?->unidadMedida->nombre ?? '—' }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ \App\Support\Cantidad::mostrar($fila['cantidad']) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums">
                                    S/ {{ \App\Support\Cantidad::mostrar($fila['costo']) }}
                                    @if ((float) $fila['descuento'] || (float) $fila['impuestos'])
                                        <p class="text-xs text-zinc-500">Descuento S/ {{ $fila['descuento'] }} · Impuesto S/ {{ $fila['impuestos'] }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex justify-end gap-1">
                                        <flux:button type="button" size="sm" variant="ghost" icon="pencil-square"
                                            wire:click="editarFila('{{ $clave }}')" aria-label="Editar {{ $articulo?->nombre ?? 'artículo' }}" />
                                        <flux:button type="button" size="sm" variant="ghost" icon="trash"
                                            wire:click="removeRow('{{ $clave }}')" aria-label="Quitar {{ $articulo?->nombre ?? 'artículo' }}" />
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-5 py-6 text-center text-zinc-500">Agrega al menos un artículo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <flux:textarea wire:model="observaciones" label="Observaciones" rows="2" maxlength="2000" />
        <p class="text-xs leading-relaxed text-zinc-500">Los precios son finales, con los impuestos que correspondan incluidos. El impuesto indicado solo se desglosa; no se suma otra vez. Los totales se calculan al guardar y se revisan antes de confirmar. Una compra al contado se confirma junto con su pago; una compra al crédito permite pagos posteriores.</p>
    </form>
</div>
