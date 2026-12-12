<div class="relative isolate" wire:poll.10s x-data
    x-on:pos-mesa-seleccionada.window="$nextTick(() => { if (window.innerWidth &lt; 1024) $el.querySelector('.pos-seleccion').scrollIntoView({block: 'start', behavior: 'smooth'}) })">
    <div class="space-y-4 {{ $turnos->isEmpty() ? 'opacity-35' : '' }}"
        @if ($turnos->isEmpty()) inert aria-hidden="true" @endif>
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading level="1" size="xl">POS</flux:heading>
                <flux:text class="mt-1">Selecciona el salón y la mesa para comenzar.</flux:text>
            </div>
            <div class="flex flex-wrap gap-2">
                <flux:button href="{{ route('pos.atenciones') }}" wire:navigate icon="clipboard-document-list">Pedidos en
                    atención</flux:button>
                <flux:button class="pos-refrescar" wire:click="$refresh" variant="ghost" icon="arrow-path"
                    aria-label="Actualizar mesas" />
                @can('pedidos.crear')
                    <flux:button variant="primary" wire:click="openForm('rapida')" icon="shopping-bag">Para llevar
                    </flux:button>
                    <flux:button variant="primary" wire:click="openForm('delivery')" icon="truck">Delivery</flux:button>
                @endcan
            </div>
        </header>
        <section
            class="pos-workspace overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
            <nav class="pos-salones border-b border-zinc-200 p-3 dark:border-zinc-700" aria-label="Salones">
                <p class="mb-3 px-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">Salones</p>
                <div class="flex gap-2 overflow-x-auto lg:flex-col">
                    @forelse($salones as $salon)
                        <button type="button" wire:click="$set('salonId', '{{ $salon->id }}')"
                            class="pos-salon whitespace-nowrap rounded-md px-3 py-3 text-left text-sm font-medium {{ $salonId === (string) $salon->id ? 'bg-zinc-900 text-white dark:bg-zinc-100 dark:text-zinc-900' : 'text-zinc-600 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800' }}"
                        aria-pressed="{{ $salonId === (string) $salon->id ? 'true' : 'false' }}">{{ $salon->nombre }}</button>@empty
                        <p class="px-2 text-sm text-zinc-500">Sin salones activos.</p>
                    @endforelse
                </div>
            </nav>
            <div class="min-w-0 p-4 lg:p-5">
                <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 class="font-semibold">{{ $salones->firstWhere('id', (int) $salonId)?->nombre ?? 'Mesas' }} <span
                            class="ml-1 text-sm font-normal text-zinc-500">{{ count($tarjetas) }} mesas</span></h2>
                    <div class="flex gap-2"><x-estado estado="mesa_libre">Disponible</x-estado><x-estado
                            estado="mesa_ocupada">Ocupada</x-estado></div>
                </div>
                <div class="pos-mesas">
                    @forelse($tarjetas as $mesa)
                        <button type="button" wire:key="pos-mesa-{{ $mesa['id'] }}"
                            wire:click="selectMesa({{ $mesa['id'] }})" wire:loading.attr="disabled"
                            wire:target="selectMesa,openOrder" aria-label="Seleccionar mesa {{ $mesa['codigo'] }}"
                            aria-pressed="{{ $mesaId === (string) $mesa['id'] && $showOpen ? 'true' : 'false' }}"
                            class="pos-mesa {{ !$mesa['ocupada'] ? 'pos-mesa-disponible' : '' }} flex flex-col items-center justify-center rounded-lg border text-center"
                            style="{{ app(\App\Services\Configuracion\IdentidadVisual::class)->estiloEstado($mesa['ocupada'] ? 'mesa_ocupada' : 'mesa_libre') }}">
                            <x-icono-mesa class="pos-mesa-icono" /><span
                                class="pos-mesa-nombre truncate font-semibold">{{ preg_match('/^mesa\b/i', $mesa['codigo']) ? $mesa['codigo'] : 'Mesa ' . $mesa['codigo'] }}</span><span
                                class="mt-1 text-xs">{{ $mesa['ocupada'] ? 'Ocupada' : 'Disponible' }}</span>
                            @if ($mesa['ocupada'])
                                @if ($mesa['pedidoId'])
                                    <span class="mt-2 flex items-center gap-1 text-xs">
                                        <flux:icon.users class="size-3.5" />{{ $mesa['personas'] ?? '—' }} personas
                                    </span>
                                    @if ($mesa['desde'])
                                        @php($minutos = max(0, (int) $mesa['desde']->diffInMinutes(now())))
                                        <span class="mt-1 text-xs">Hace
                                            {{ $minutos >= 60 ? intdiv($minutos, 60) . ' h ' : '' }}{{ $minutos % 60 }}
                                            min</span>
                                    @endif
                                    <span class="mt-2 max-w-full truncate text-xs font-medium">
                                        {{ $mesa['mozo'] ?? 'Sin responsable' }}</span>
                                @else<span class="mt-3 text-xs">Atención de otro responsable</span>
                                @endif
                            @elseif($mesa['capacidad'])
                                <span class="mt-2 text-xs opacity-70">Hasta {{ $mesa['capacidad'] }} personas</span>
                            @endif
                        </button>
                    @empty<p class="col-span-full py-16 text-center text-sm text-zinc-500">Este salón todavía no
                            tiene mesas disponibles en su configuración.</p>
                    @endforelse
                </div>
            </div>
            <aside
                class="pos-seleccion {{ !$showOpen ? 'pos-seleccion-vacia' : '' }} flex flex-col border-t border-zinc-200 bg-zinc-50/70 dark:border-zinc-700 dark:bg-zinc-950/30"
                aria-label="Atención seleccionada">
                @if (!$showOpen)
                    <div
                        class="flex flex-1 flex-col items-center justify-center gap-3 px-6 py-20 text-center text-zinc-500">
                        <x-icono-mesa class="h-16 w-20 opacity-60" />
                        <h2 class="font-semibold text-zinc-800 dark:text-zinc-200">Selecciona una mesa</h2>
                        <p class="max-w-56 text-sm">Abre una atención o continúa con el pedido de una mesa ocupada.</p>
                    </div>
                @else
                    <div
                        class="flex items-start justify-between gap-2 border-b border-zinc-200 p-5 dark:border-zinc-700">
                        <div>
                            <h2 class="font-semibold">
                                {{ $modalidad === 'mesa' ? (preg_match('/^mesa\b/i', $seleccionada['codigo'] ?? '') ? $seleccionada['codigo'] : 'Mesa ' . ($seleccionada['codigo'] ?? '')) : ($modalidad === 'rapida' ? 'Para llevar' : 'Delivery') }}
                            </h2>
                            <p class="mt-1 text-xs text-zinc-500">
                                {{ $modalidad === 'mesa' ? $salones->firstWhere('id', (int) $salonId)?->nombre ?? '' : 'Nueva atención' }}
                            </p>
                        </div>
                        <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="$set('showOpen', false)"
                            aria-label="Cancelar selección" />
                    </div>
                    @if ($modalidad === 'mesa' && ($seleccionada['ocupada'] ?? false))
                        <div class="flex-1 space-y-4 p-5"><x-estado estado="mesa_ocupada">Mesa ocupada</x-estado>
                            @if ($seleccionada['pedidoId'])
                                <dl class="space-y-4 text-sm">
                                    <div>
                                        <dt class="text-zinc-500">Mozo</dt>
                                        <dd class="mt-1 font-medium">{{ $seleccionada['mozo'] }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-zinc-500">Personas</dt>
                                        <dd class="mt-1 font-medium">{{ $seleccionada['personas'] ?? 'Sin registrar' }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt class="text-zinc-500">Apertura</dt>
                                        <dd class="mt-1">{{ $seleccionada['desde']?->format('d/m/Y H:i') }}</dd>
                                    </div>
                            </dl>@else<p class="text-sm text-zinc-500">Esta atención pertenece a otro responsable y
                                    no está incluida en tus permisos.</p>
                            @endif
                        </div>
                        @if ($seleccionada['pedidoId'])
                            <div class="border-t border-zinc-200 p-4 dark:border-zinc-700">
                                <flux:button class="pos-continuar w-full" variant="primary" icon:trailing="arrow-right"
                                    href="{{ route('pos.pedido', $seleccionada['pedidoId']) }}" wire:navigate>Continuar
                                    pedido</flux:button>
                            </div>
                        @endif
                    @else
                        @can('pedidos.crear')
                            <form wire:submit="openOrder" class="flex flex-1 flex-col">
                                <div class="flex-1 space-y-5 p-5">
                                    @if ($errors->any())
                                        <div role="alert"
                                            class="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                                            {{ $errors->first() }}</div>
                                    @endif
                                    @if ($modalidad === 'mesa')
                                        <div>
                                            <p class="mb-3 text-sm font-medium">Número de personas</p>
                                            <div
                                                class="flex items-center justify-between gap-2 rounded-md border border-zinc-200 bg-white p-2 dark:border-zinc-700 dark:bg-zinc-900">
                                                <flux:button class="pos-comensales-control" type="button" variant="ghost"
                                                    icon="minus" wire:click="cambiarPersonas(-1)"
                                                    aria-label="Quitar una persona" /><input type="number"
                                                    wire:model="comensales" aria-label="Número de personas"
                                                    min="1" max="65535" step="1"
                                                    class="w-20 border-0 bg-transparent text-center text-xl font-semibold outline-none">
                                                <flux:button class="pos-comensales-control" type="button"
                                                    variant="ghost" icon="plus" wire:click="cambiarPersonas(1)"
                                                    aria-label="Agregar una persona" />
                                            </div>
                                            <div class="mt-3 grid grid-cols-5 gap-2">
                                                @foreach ([1, 2, 3, 4, 6] as $cantidad)
                                                    <flux:button type="button" size="sm"
                                                        wire:click="$set('comensales','{{ $cantidad }}')">
                                                        {{ $cantidad }}</flux:button>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                    <div class="flex items-center gap-3 rounded-md bg-white p-3 dark:bg-zinc-900">
                                        <flux:icon.user-circle class="size-8 text-zinc-400" />
                                        <div class="min-w-0">
                                            <p class="text-xs text-zinc-500">Mozo / responsable</p>
                                            <p class="truncate text-sm font-medium">{{ $actor->name }}</p>
                                            <p class="text-xs text-zinc-500">Asignado automáticamente</p>
                                        </div>
                                    </div>
                                    @if ($turnos->count() > 1)
                                        <flux:select wire:model="turnoId" label="Caja de operación">
                                            @foreach ($turnos as $turno)
                                                <option value="{{ $turno->id }}">{{ $turno->caja->nombre }}</option>
                                            @endforeach
                                        </flux:select>
                                    @elseif($turnos->count() === 1)
                                        <p class="text-xs text-zinc-500">Caja: {{ $turnos->first()->caja->nombre }}</p>
                                    @endif
                                    @if ($modalidad === 'delivery')
                                        <flux:input wire:model="destinatario" label="Destinatario" maxlength="150"
                                            required />
                                        <flux:input wire:model="telefono" label="Teléfono" maxlength="30" required />
                                        <flux:input wire:model="direccion" label="Dirección" maxlength="250" required />
                                        <flux:input wire:model="referencia" label="Referencia (opcional)"
                                            maxlength="250" />
                                        <flux:input wire:model="costoEnvio" label="Costo de envío (S/)"
                                            inputmode="decimal" />
                                    @endif
                                </div>
                                <div class="border-t border-zinc-200 p-4 dark:border-zinc-700">
                                    <flux:button class="pos-continuar w-full" type="submit" variant="primary"
                                        icon:trailing="arrow-right" wire:loading.attr="disabled"
                                        :disabled="$turnos->isEmpty()">Continuar</flux:button>
                                </div>
                            </form>
                        @endcan
                    @endif
                @endif
            </aside>
        </section>
    </div>

    @if ($turnos->isEmpty())
        <section data-pos-caja-cerrada hidden>
            <template data-pos-caja-icono>
                <flux:icon.lock-closed class="mx-auto size-16 text-zinc-400 dark:text-zinc-300" />
            </template>
            <h2 class="font-semibold" data-pos-caja-titulo>Caja cerrada</h2>
            @canany(['cajas.ver_propias', 'cajas.ver_todas'])
                <p class="mt-2 text-sm" data-pos-caja-mensaje>Abre una caja para comenzar a usar el POS.</p>
                <flux:button href="{{ route('cajas.index') }}" wire:navigate variant="primary" color="amber"
                    icon="arrow-right" class="mt-4" data-pos-caja-enlace>
                    Abrir caja
                </flux:button>
            @else
                <p class="mt-2 text-sm" data-pos-caja-mensaje>Pide al encargado que abra una caja para comenzar a usar el
                    POS.</p>
            @endcanany
        </section>
    @endif
</div>
