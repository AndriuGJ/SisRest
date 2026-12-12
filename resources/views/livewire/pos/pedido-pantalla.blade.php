<div class="space-y-3" x-data>
    <header class="flex flex-wrap items-center justify-between gap-3"><div><flux:heading level="1" size="xl">{{ $pedido->modalidad->value === 'mesa' ? 'Mesa '.($pedido->mesa_codigo ?? $pedido->mesa?->codigo) : ($pedido->modalidad->value === 'rapida' ? 'Para llevar' : 'Delivery') }}</flux:heading><p class="mt-1 text-xs text-zinc-500">{{ $pedido->mozo_nombre ?? $pedido->mozo?->name }}{{ $pedido->salon_nombre ? ' · '.$pedido->salon_nombre : '' }}</p></div><div class="flex gap-2"><flux:button class="lg:hidden" x-on:click="document.getElementById('pedido-resumen').scrollIntoView({block:'start',behavior:'smooth'})" icon="shopping-bag">Ver pedido</flux:button><flux:button class="pos-refrescar" icon="arrow-path" wire:click="refreshPedido" aria-label="Actualizar pedido"/><flux:button href="{{ route('pos.index') }}" wire:navigate icon="squares-2x2">Mesas</flux:button></div></header>
    @if($errors->any())<div role="alert" class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $errors->first() }}</div>@endif
    @php($editable = !in_array($pedido->estado->value,['cerrado','anulado'],true))
    <section class="pedido-workspace overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <nav class="pedido-categorias border-b border-zinc-200 p-3 dark:border-zinc-700" aria-label="Categorías de productos"><p class="mb-3 px-2 text-xs font-semibold uppercase tracking-wide text-zinc-500">Categorías</p><div class="flex gap-1 overflow-x-auto lg:flex-col"><button type="button" wire:click="$set('categoriaId','')" class="pedido-categoria {{ $categoriaId === '' ? 'pedido-categoria-activa' : '' }}" aria-pressed="{{ $categoriaId === '' ? 'true' : 'false' }}">Todos</button>@foreach($categorias as $categoria)<button type="button" wire:click="$set('categoriaId','{{ $categoria->id }}')" class="pedido-categoria {{ $categoriaId === (string)$categoria->id ? 'pedido-categoria-activa' : '' }}" aria-pressed="{{ $categoriaId === (string)$categoria->id ? 'true' : 'false' }}">{{ $categoria->nombre }}</button>@endforeach</div></nav>
        <div id="pedido-catalogo" class="pedido-catalogo min-w-0 space-y-3 p-3"><flux:input wire:model.live.debounce.300ms="search" aria-label="Buscar producto" placeholder="Buscar producto por nombre o código…" icon="magnifying-glass" type="search"/>
            <div class="pedido-productos">@forelse($productos as $producto)@php($disponible = app(\App\Services\Pos\CatalogoPos::class)->disponible($producto))
                <button type="button" wire:key="catalogo-{{ $producto->id }}" wire:click="addProduct({{ $producto->id }})" wire:loading.attr="disabled" wire:target="addProduct,anadir,confirmSend" @disabled(!$editable || !auth()->user()->can('pedidos.editar') || bccomp($disponible,'0',4)<=0) class="pedido-producto {{ bccomp($disponible,'0',4)<=0 ? 'pedido-producto-agotado' : '' }} group relative overflow-hidden border border-zinc-300 bg-white text-left dark:border-zinc-700 dark:bg-zinc-900" aria-label="Agregar {{ $producto->nombre }}">
                    <div class="pedido-producto-foto relative overflow-hidden bg-zinc-100 dark:bg-zinc-800">@if($producto->imagen_ruta)<img src="{{ $producto->imagen_url }}" alt="" class="h-full w-full object-cover" loading="lazy">@else<div class="flex h-full items-center justify-center text-zinc-300"><flux:icon.cube class="size-10"/></div>@endif
                        <span class="pedido-producto-precio">S/ {{ $producto->precio_venta }}</span>
                        <p class="pedido-producto-nombre">{{ $producto->nombre }}</p>
                        <div class="pedido-producto-disponibilidad"><x-estado :estado="bccomp($disponible,'0',4)>0 ? 'activo' : 'agotado'">{{ bccomp($disponible,'0',4)>0 ? 'Disponible '.\App\Support\Cantidad::mostrar($disponible) : 'Agotado 0' }}</x-estado></div>
                    </div>
                    <p class="pedido-producto-categoria truncate">{{ $producto->categoria?->nombre }}</p>
                </button>
            @empty<p class="col-span-full py-16 text-center text-sm text-zinc-500">No se encontraron productos.</p>@endforelse</div><div>{{ $productos->links() }}</div>
        </div>
        <aside id="pedido-resumen" class="pedido-resumen flex min-w-0 flex-col border-t border-zinc-200 dark:border-zinc-700">
            <div class="flex items-start justify-between gap-3 border-b border-zinc-200 p-4 dark:border-zinc-700"><div class="min-w-0"><h2 class="font-semibold">Pedido</h2><p class="pedido-codigo mt-1 break-all text-[10px]">{{ $pedido->folio() }}</p><p class="pedido-responsable mt-2 flex items-center gap-1 text-xs"><flux:icon.user class="size-4 shrink-0"/>{{ $pedido->mozo_nombre ?? $pedido->mozo?->name }}</p><div class="mt-2"><x-estado :estado="$pedido->estado->value">{{ ucfirst(str_replace('_',' ',$pedido->estado->value)) }}</x-estado></div></div>@if($editable)<div class="flex items-center gap-2">@can('pedidos.enviar')<flux:button class="pedido-anadir" variant="primary" size="sm" wire:click="anadir" wire:loading.attr="disabled" :disabled="count($filasVista) === 0" icon="plus">Añadir</flux:button>@endcan
                @can('pedidos.anular_enviados')@if(!$pedido->mesa_id || auth()->user()->can('mesas.liberar'))<flux:button class="pedido-anular-total" size="sm" variant="ghost" icon="no-symbol" wire:click="openCancelOrder" aria-label="Anular pedido completo" title="Anular pedido completo"/>@endif @endcan</div>@endif</div>
            <div class="pedido-lineas flex-1 divide-y divide-zinc-100 dark:divide-zinc-800">
            @forelse($gruposPedido as $grupoKey=>$grupo)
                <article wire:key="grupo-pedido-{{ $grupoKey }}" class="space-y-2 p-4 {{ count($grupo['borradores']) ? 'bg-amber-50/50 dark:bg-amber-950/10' : '' }}"><div class="flex items-start justify-between gap-3"><div class="min-w-0"><h3 class="text-sm font-medium">{{ $grupo['nombre'] }}</h3><p class="mt-1 text-xs text-zinc-500">{{ \App\Support\Cantidad::mostrar($grupo['cantidad']) }} × S/ {{ $grupo['precio'] }}</p></div><strong class="whitespace-nowrap text-sm">S/ {{ $grupo['importe'] }}</strong></div>
                    @if($grupo['nota'] !== '')<p class="flex gap-1 text-xs text-zinc-500"><flux:icon.chat-bubble-left class="size-3.5 shrink-0"/>{{ $grupo['nota'] }}</p>@endif
                    @foreach($grupo['borradores'] as $clave=>$fila)<div wire:key="carrito-{{ $clave }}" class="space-y-2"><div class="flex flex-wrap items-center justify-between gap-2"><span class="text-[11px] font-medium text-amber-700 dark:text-amber-300">{{ $grupo['confirmados']->isEmpty() ? 'Por añadir' : 'Unidades adicionales por añadir' }}</span><div class="flex items-center gap-1">@if($editable)@can('pedidos.editar')<flux:button class="pedido-accion-nota" size="sm" variant="ghost" icon="chat-bubble-left" wire:click="editarNota('{{ $clave }}')" aria-label="Nota de {{ $grupo['nombre'] }}"/><flux:button class="pedido-accion-quitar" size="sm" variant="ghost" icon="trash" wire:click="removeRow('{{ $clave }}')" aria-label="Quitar {{ $grupo['nombre'] }}"/>@endcan @endif</div></div>
                    <div class="pedido-cantidad inline-flex items-center overflow-hidden rounded-md border border-yellow-300 bg-white dark:bg-zinc-900"><flux:button size="sm" variant="ghost" icon="minus" wire:click="cambiarCantidad('{{ $clave }}',-1)" :disabled="!$editable" aria-label="Reducir cantidad de {{ $grupo['nombre'] }}"/><input type="number" wire:model.live.debounce.400ms="filas.{{ $clave }}.cantidad" min="1" max="9999" step="1" class="w-16 border-0 bg-transparent text-center text-sm outline-none" aria-label="Cantidad de {{ $grupo['nombre'] }}" @disabled(!$editable)><flux:button size="sm" variant="ghost" icon="plus" wire:click="cambiarCantidad('{{ $clave }}',1)" :disabled="!$editable" aria-label="Aumentar cantidad de {{ $grupo['nombre'] }}"/></div></div>@endforeach
                    @if($grupo['confirmados']->isNotEmpty())<details class="pt-1"><summary class="cursor-pointer text-xs text-zinc-500">Entrega y opciones · {{ $grupo['confirmados']->count() }} {{ $grupo['confirmados']->count() === 1 ? 'registro' : 'registros' }}</summary><div class="mt-3">@include('livewire.pos.confirmados',['confirmadosVista'=>$grupo['confirmados']])</div></details>@endif
                </article>
            @empty<div class="flex flex-col items-center justify-center gap-3 px-5 py-20 text-center text-zinc-400"><flux:icon.shopping-bag class="size-14"/><p class="font-medium">Agrega productos</p><p class="text-xs">Selecciona productos del catálogo y pulsa Añadir.</p></div>@endforelse
            </div>
            <div class="space-y-3 border-t border-zinc-200 bg-white p-4 dark:border-zinc-700 dark:bg-zinc-900"><div class="flex items-center justify-between"><span class="text-sm font-medium">Total del pedido</span><strong class="text-xl" data-pos-total>S/ {{ $total }}</strong></div>
                @if($editable)@can('cobros.crear')<div class="pedido-pago-acciones grid grid-cols-2"><flux:button class="pedido-dividir" wire:click="irCobro" icon="squares-plus">Dividir cuenta</flux:button><flux:button class="pedido-cobrar" variant="primary" wire:click="irCobro" icon="banknotes">Cobrar</flux:button></div>@endcan @endif
                @if($editable && $cuentaPagada)@can('pedidos.editar')@if(!$pedido->mesa_id || auth()->user()->can('mesas.liberar'))<flux:button class="w-full" variant="primary" icon="check-circle" wire:click="requestClose" wire:loading.attr="disabled">Finalizar y liberar mesa</flux:button>@endif @endcan @endif
                <details><summary class="cursor-pointer text-xs text-zinc-500">Más opciones</summary><div class="mt-3 space-y-3">
                    @if($editable)<flux:select wire:model="turnoId" label="Caja de operación"><option value="">Seleccionar caja</option>@foreach($turnos as $turno)<option value="{{ $turno->id }}">{{ $turno->caja->nombre }}</option>@endforeach</flux:select>@can('pedidos.editar')<flux:button class="w-full" wire:click="save" wire:loading.attr="disabled">Guardar sin enviar</flux:button>@if($pedido->detalles->where('estado.value','confirmado')->isEmpty() && (!$pedido->mesa_id || auth()->user()->can('mesas.liberar')))<flux:button class="w-full" variant="ghost" wire:click="openDiscard">Descartar borrador</flux:button>@endif @endcan @endif
                    @canany(['impresion.comandas','impresion.precuentas'])<flux:button class="w-full" icon="printer" wire:click="openPrinting">Comandas / precuenta</flux:button>@endcanany
                    @if($pedido->delivery)<p class="text-xs text-zinc-500">{{ $pedido->delivery->destinatario }} · {{ $pedido->delivery->telefono }}<br>{{ $pedido->delivery->direccion }} · Envío: S/ {{ $pedido->delivery->costo_envio }}</p>@endif
                    <p class="text-xs text-zinc-500">{{ $cuentaPagada ? 'Cuenta pagada.' : 'Cuenta pendiente de cobro.' }}</p>
                </div></details>
            </div>
        </aside>
    </section>
    @include('livewire.pos.historial-productos')
    <livewire:pos.acciones-producto :pedido-id="$pedido->id" :key="'acciones-pedido-'.$pedido->id" />
    <flux:modal wire:model="showNote" :closable="false" class="w-[calc(100%-2rem)] max-w-lg rounded-lg! p-0!">
        <form wire:submit="guardarNota">
            <header class="flex items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-zinc-700">
                <div class="flex min-w-0 items-center gap-2">
                    <flux:heading class="min-w-0 wrap-break-word text-sm! font-medium! uppercase text-slate-700! dark:text-slate-100!">
                        {{ $productoNota?->nombre ?? 'Notas del producto' }}
                    </flux:heading>
                    @if ($cantidadNota !== null)
                        <span class="shrink-0 rounded-md bg-amber-400 px-2 py-0.5 text-xs font-semibold tabular-nums text-amber-950"
                            aria-label="Cantidad: {{ $cantidadNota }}">{{ $cantidadNota }}</span>
                    @endif
                </div>
                <flux:modal.close>
                    <flux:button type="button" variant="ghost" size="sm" icon="x-mark"
                        aria-label="Cerrar notas" class="text-slate-500! dark:text-slate-300!" />
                </flux:modal.close>
            </header>

            <div class="space-y-6 px-4 py-7">
                @if ($opcionesNota !== [])
                    <div class="grid items-start gap-x-6 gap-y-3 sm:grid-cols-2" role="group" aria-label="Notas del producto">
                        @foreach ($opcionesNota as $opcion => $texto)
                            <flux:checkbox wire:key="pos-{{ $opcion }}" wire:model="notasSeleccionadas"
                                value="{{ $opcion }}" :label="$texto"
                                class="[--color-accent:var(--color-lime-600)] [--color-accent-foreground:white] dark:[--color-accent:var(--color-lime-500)] [&_[data-flux-checkbox-indicator]]:rounded-xs [&:not([data-checked])_[data-flux-checkbox-indicator]]:border-slate-500" />
                        @endforeach
                    </div>
                @endif

                @if ($showNewNote)
                    <div class="space-y-2">
                        <flux:textarea wire:model="nuevaNota" label="Nueva nota" maxlength="500" rows="2"
                            placeholder="Escribe la indicación para este producto" />
                        <flux:button type="button" size="sm" icon="plus" wire:click="agregarNuevaNota">
                            Agregar nota
                        </flux:button>
                    </div>
                @else
                    <p class="text-sm text-slate-600 dark:text-slate-300">
                        Si la indicación no aparece en la lista, agrega una
                        <button type="button" wire:click="$set('showNewNote', true)"
                            class="rounded-sm px-1 text-xs font-semibold uppercase tracking-wide text-rose-700 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-rose-300">Nueva nota</button>
                    </p>
                @endif

                @error('notaEdicion')<p role="alert" class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
                @error('notasSeleccionadas.*')<p role="alert" class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
            </div>

            <footer class="flex justify-end border-t border-slate-200 px-4 py-4 dark:border-zinc-700">
                <flux:button type="submit" variant="primary" color="green">Aceptar</flux:button>
            </footer>
        </form>
    </flux:modal>
    @foreach ([
        ['permiso' => 'pedidos.anular_enviados', 'modal' => 'showCancelOrder', 'accion' => 'reviewCancelOrder',
            'titulo' => 'Anular pedido completo', 'mensaje' => 'Se anularán los productos y los borradores, y se liberará la mesa. Solo aplica a pedidos sin cobros ni entregas.', 'boton' => 'Revisar anulación'],
        ['permiso' => 'pedidos.editar', 'modal' => 'showDiscard', 'accion' => 'requestDiscard',
            'titulo' => 'Descartar borrador completo', 'mensaje' => 'El borrador quedará anulado y la mesa se liberará. Las existencias y los pagos se conservan.', 'boton' => 'Revisar descarte'],
    ] as $anulacion)
        @can($anulacion['permiso'])
            <flux:modal wire:model="{{ $anulacion['modal'] }}" class="w-[calc(100%-2rem)] max-w-lg rounded-lg! p-0!">
                <form wire:submit="{{ $anulacion['accion'] }}">
                    <header class="border-b border-slate-200 px-5 py-4 pr-16 dark:border-zinc-700">
                        <flux:heading level="2" size="lg">{{ $anulacion['titulo'] }}</flux:heading>
                        <flux:text class="mt-1">{{ $pedido->folio() }}</flux:text>
                    </header>
                    <div class="space-y-5 px-5 py-6">
                        @if ($errors->any())
                            <p role="alert" class="text-sm text-red-700 dark:text-red-300">{{ $errors->first() }}</p>
                        @endif
                        <x-pos.motivos-anulacion :motivos="$motivosAnulacion" :grupo="$anulacion['modal']" />
                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ $anulacion['mensaje'] }}</p>
                    </div>
                    <footer class="flex flex-wrap justify-end gap-2 border-t border-slate-200 px-5 py-4 dark:border-zinc-700">
                        <flux:button type="button" variant="ghost" wire:click="cancelarConfirmacionAnulacion">Cancelar</flux:button>
                        <flux:button type="submit" variant="danger" icon="no-symbol" wire:loading.attr="disabled">{{ $anulacion['boton'] }}</flux:button>
                    </footer>
                </form>
            </flux:modal>
        @endcan
    @endforeach
    <x-pos.confirmar-anulacion :resumen="$resumenAnulacion" :confirmar="$tipoAnulacionRevisada === 'borrador' ? 'confirmDiscard' : 'confirmCancelOrder'" />
    <div class="fixed bottom-20 right-4 z-40 flex flex-col gap-2 lg:hidden">
        <button type="button" x-on:click="window.scrollTo({ top: 0, behavior: 'smooth' })"
            class="pedido-scroll-control flex items-center justify-center bg-slate-700/90 text-white shadow-lg transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-700"
            aria-label="Ir al inicio de la página" title="Subir">
            <flux:icon.chevron-up class="size-5" />
        </button>
        <button type="button" x-on:click="window.scrollTo({ top: document.documentElement.scrollHeight, behavior: 'smooth' })"
            class="pedido-scroll-control flex items-center justify-center bg-slate-700/90 text-white shadow-lg transition hover:bg-slate-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-slate-700"
            aria-label="Ir al final de la página" title="Bajar">
            <flux:icon.chevron-down class="size-5" />
        </button>
    </div>
</div>
