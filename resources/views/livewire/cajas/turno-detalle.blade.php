<div class="space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div class="min-w-0 flex-1">
            <p class="text-xs uppercase tracking-wide text-zinc-500">Caja · turno {{ $turno->id }}</p>
            <flux:heading level="1" size="xl" class="break-words">
                {{ $turno->caja_nombre ?? $turno->caja->nombre }}</flux:heading>
            <flux:text class="mt-1 break-words">{{ $turno->responsable_nombre ?? $turno->usuario->name }} · apertura
                {{ $turno->abierta_at->format('d/m/Y H:i') }}</flux:text>
        </div>
        <div class="flex flex-wrap gap-2">
            <flux:button variant="filled" color="blue" icon="arrow-left" href="{{ route('cajas.index') }}" wire:navigate>
                Volver a cajas
            </flux:button>
            <flux:button variant="ghost" icon="arrow-path" wire:click="$refresh" aria-label="Actualizar turno" />
            @if ($turno->estado->value === 'abierta')
                @can('cajas.registrar_ingreso')
                    <flux:button wire:click="openMovement('ingreso')" icon="plus">Ingreso</flux:button>
                @endcan
                @can('cajas.registrar_egreso')
                    <flux:button wire:click="openMovement('egreso')" icon="minus">Egreso</flux:button>
                @endcan
                @can('cajas.retirar')
                    <flux:button wire:click="openMovement('retiro')">Retiro</flux:button>
                @endcan
                @can('cajas.arquear')
                    <flux:button wire:click="openCount('parcial')">Arqueo parcial</flux:button>
                @endcan
                @can('cajas.cerrar')
                    <flux:button variant="primary" wire:click="openCount('cierre')" icon="lock-closed">Cerrar caja
                    </flux:button>
                @endcan
            @endif
        </div>
    </div>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5">
        @foreach (['fondo' => 'Fondo inicial', 'ingresos' => 'Ingresos en efectivo', 'egresos' => 'Egresos en efectivo', 'retiros' => 'Retiros', 'esperado' => 'Efectivo esperado'] as $campo => $etiqueta)
            <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
                <p class="text-xs text-zinc-500">{{ $etiqueta }}</p>
                <p class="mt-2 text-xl font-semibold" data-cash-summary="{{ $campo }}">S/ {{ $resumen[$campo] }}
                </p>
            </div>
        @endforeach
    </div>
    @if ($cierre)
        <div class="rounded-lg border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <flux:heading level="2">Turno cerrado</flux:heading><span
                    class="text-xs text-zinc-500">{{ $turno->cerrada_at?->format('d/m/Y H:i') }}</span>
            </div>
            <dl class="mt-4 grid gap-4 sm:grid-cols-3">
                <div>
                    <dt class="text-xs text-zinc-500">Esperado al cierre</dt>
                    <dd class="mt-1 font-semibold">S/ {{ $cierre->efectivo_esperado }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-zinc-500">Efectivo contado</dt>
                    <dd class="mt-1 font-semibold">S/ {{ $cierre->efectivo_contado }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-zinc-500">Diferencia (contado − esperado)</dt>
                    <dd
                        class="mt-1 font-semibold {{ bccomp($cierre->diferencia, '0', 2) === 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300' }}">
                        S/ {{ $cierre->diferencia }}</dd>
                </div>
            </dl>
            @if ($cierre->observaciones)
                <p class="mt-4 whitespace-pre-line text-sm text-zinc-500">{{ $cierre->observaciones }}</p>
            @endif
        </div>
    @endif
    <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <flux:heading level="2">Cobros de ventas por medio de pago</flux:heading><span
                class="text-sm font-semibold">Total cobrado: S/ {{ $resumen['cobrado'] }}</span>
        </div>
        @if ($resumen['medios'])
            <div class="mt-4 flex flex-wrap gap-x-8 gap-y-3">
                @foreach ($resumen['medios'] as $medio)
                    <div>
                        <p class="text-xs text-zinc-500">{{ $medio['nombre'] }}</p>
                        <p class="mt-1 text-sm font-medium">S/ {{ $medio['monto'] }}</p>
                    </div>
                @endforeach
            </div>
        @else<p class="mt-3 text-sm text-zinc-500">Sin cobros de ventas registrados en este turno.</p>
        @endif
        <p class="mt-3 text-xs text-zinc-500">
            Cobros confirmados antes de devoluciones. El efectivo esperado se calcula con el fondo y los movimientos
            físicos; no suma los cobros digitales.</p>
    </div>
    <div class="rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
        <flux:heading level="2">Devoluciones registradas en este turno</flux:heading>
        <div class="mt-3 flex flex-wrap gap-6 text-sm">
            <p>Devuelto: <strong>S/ {{ $resumen['devuelto'] ?? '0.00' }}</strong></p>
            <p>Cobrado menos devuelto: <strong>S/ {{ $resumen['neto_cobrado'] ?? $resumen['cobrado'] }}</strong></p>
        </div>
        <div class="mt-3 flex flex-wrap gap-6 text-sm">
            @foreach ($resumen['devoluciones_medios'] ?? [] as $medio)
                <p>{{ $medio['nombre'] }}: S/ {{ $medio['monto'] }}</p>
            @endforeach
        </div>
        <p class="mt-2 text-xs text-zinc-500">Puede incluir devoluciones de cobros de turnos anteriores. Solo los
            reintegros en efectivo generan egreso físico. Este neto no es el saldo de caja.</p>
    </div>
    <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
        <div class="flex flex-wrap items-end justify-between gap-4 border-b border-zinc-200 p-4 dark:border-zinc-700">
            <flux:heading level="2">Movimientos de efectivo</flux:heading>
            <div class="grid w-full gap-3 sm:w-auto sm:grid-cols-2">
                <flux:select wire:model.live="tipoFilter" label="Tipo de movimiento">
                    <option value="">Todos</option>
                    <option value="ingreso">Ingresos</option>
                    <option value="egreso">Egresos</option>
                    <option value="retiro">Retiros</option>
                </flux:select>
                <flux:select wire:model.live="origenFilter" label="Origen">
                    <option value="">Todos</option>
                    <option value="manual">Manual</option>
                    <option value="proveedor">Pago a proveedor</option>
                    <option value="venta">Cobro de venta</option>
                    <option value="devolucion">Devolución de venta</option>
                    <option value="otros">Otros movimientos</option>
                </flux:select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-zinc-50 text-xs text-zinc-500 dark:bg-zinc-900">
                    <tr>
                        <th class="px-4 py-3">Fecha / responsable</th>
                        <th class="px-4 py-3">Tipo</th>
                        <th class="px-4 py-3">Concepto / motivo</th>
                        <th class="px-4 py-3">Origen</th>
                        <th class="px-4 py-3 text-right">Monto</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                    @forelse($movimientos as $movimiento)
                        <tr wire:key="movimiento-{{ $movimiento->id }}">
                            <td class="whitespace-nowrap px-4 py-3">
                                {{ $movimiento->registrado_at->format('d/m/Y H:i') }}<p
                                    class="mt-1 text-xs text-zinc-500">{{ $movimiento->usuario->name }}</p>
                            </td>
                            <td class="px-4 py-3">
                                <flux:badge size="sm"
                                    :color="$movimiento->tipo->value === 'ingreso' ? 'green' : 'amber'">
                                    {{ ucfirst($movimiento->tipo->value) }}</flux:badge>
                            </td>
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ $movimiento->conceptoVisible() }}</p>
                                <p class="mt-1 max-w-sm whitespace-pre-line text-xs text-zinc-500">
                                    {{ $movimiento->motivo }}</p>
                            </td>
                            <td class="px-4 py-3 text-xs text-zinc-500">
                                {{ !$movimiento->origen_type ? 'Manual' : ($movimiento->origen_type === \App\Models\PagoCompra::class ? 'Pago a proveedor' : ($movimiento->origen_type === \App\Models\Pago::class ? 'Cobro de venta' : ($movimiento->origen_type === \App\Models\DevolucionPago::class ? 'Devolución de venta' : 'Operación del sistema'))) }}
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right font-medium">
                                {{ $movimiento->tipo->value === 'ingreso' ? '+' : '−' }} S/ {{ $movimiento->monto }}
                            </td>
                    </tr>@empty<tr>
                            <td colspan="5" class="px-4 py-8 text-center text-zinc-500">Sin movimientos con estos
                                filtros.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-zinc-200 p-4 dark:border-zinc-700">{{ $movimientos->links() }}</div>
    </div>
    <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-700">
        <div class="border-b border-zinc-200 px-4 py-3 dark:border-zinc-700">
            <flux:heading level="2">Arqueos del turno</flux:heading>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-zinc-50 text-xs text-zinc-500 dark:bg-zinc-900">
                    <tr>
                        <th class="px-4 py-3">Fecha / responsable</th>
                        <th class="px-4 py-3">Tipo</th>
                        <th class="px-4 py-3">Esperado</th>
                        <th class="px-4 py-3">Contado</th>
                        <th class="px-4 py-3">Diferencia / observaciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-700">
                    @forelse($arqueos as $arqueo)
                        <tr wire:key="arqueo-{{ $arqueo->id }}">
                            <td class="whitespace-nowrap px-4 py-3">{{ $arqueo->contado_at->format('d/m/Y H:i') }}<p
                                    class="mt-1 text-xs text-zinc-500">{{ $arqueo->usuario->name }}</p>
                            </td>
                            <td class="px-4 py-3">{{ $arqueo->tipo->value === 'cierre' ? 'Cierre' : 'Parcial' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">S/ {{ $arqueo->efectivo_esperado }}</td>
                            <td class="whitespace-nowrap px-4 py-3">S/ {{ $arqueo->efectivo_contado }}</td>
                            <td class="px-4 py-3">
                                <p
                                    class="whitespace-nowrap font-medium {{ bccomp($arqueo->diferencia, '0', 2) === 0 ? 'text-zinc-500' : 'text-amber-700 dark:text-amber-300' }}">
                                    S/ {{ $arqueo->diferencia }}</p>
                                <p class="mt-1 max-w-sm whitespace-pre-line text-xs text-zinc-500">
                                    {{ $arqueo->observaciones }}</p>
                            </td>
                    </tr>@empty<tr>
                            <td colspan="5" class="px-4 py-8 text-center text-zinc-500">Aún no se registraron
                                arqueos.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-zinc-200 p-4 dark:border-zinc-700">{{ $arqueos->links() }}</div>
    </div>
    @if ($turno->observaciones)
        <p class="whitespace-pre-line text-xs text-zinc-500">Apertura: {{ $turno->observaciones }}</p>
    @endif
    @if ($turno->estado->value === 'abierta')
        @canany(['cajas.registrar_ingreso', 'cajas.registrar_egreso', 'cajas.retirar'])
            <flux:modal wire:model="showMovement" class="md:w-lg">
                <div class="space-y-5">
                    <flux:heading level="2" size="lg">Registrar {{ $tipoMovimiento }} de efectivo
                    </flux:heading>
                    <flux:input wire:model="monto" label="Monto en efectivo (S/)" inputmode="decimal" />
                    <flux:input wire:model="concepto" label="Concepto" maxlength="100" />
                    <flux:textarea wire:model="motivo" label="Motivo del movimiento" rows="2" maxlength="500" />
                    <div class="flex justify-end gap-2">
                        <flux:button wire:click="$set('showMovement', false)">Cancelar</flux:button>
                        <flux:button variant="primary" wire:click="reviewMovement" wire:loading.attr="disabled">Revisar
                            movimiento</flux:button>
                    </div>
                </div>
            </flux:modal>
        @endcanany
        @canany(['cajas.arquear', 'cajas.cerrar'])
            <flux:modal wire:model="showCount" class="md:w-lg">
                <div class="space-y-5">
                    <flux:heading level="2" size="lg">
                        {{ $tipoArqueo === 'cierre' ? 'Cierre de turno' : 'Arqueo parcial' }}</flux:heading>
                    <flux:text>Cuenta únicamente el dinero físico de la caja.</flux:text>
                    <p class="text-sm">Efectivo esperado al iniciar la revisión: <strong>S/
                            {{ $revision['esperado'] ?? '0.00' }}</strong></p>
                    <flux:input wire:model="contado" label="Efectivo contado (S/)" inputmode="decimal" />
                    <flux:textarea wire:model="observaciones" label="Observaciones del arqueo"
                        description="Explica cualquier diferencia encontrada." rows="3" maxlength="2000" />
                    <div class="flex justify-end gap-2">
                        <flux:button wire:click="$set('showCount', false)">Cancelar</flux:button>
                        <flux:button variant="primary" wire:click="reviewCount" wire:loading.attr="disabled">Revisar
                            arqueo</flux:button>
                    </div>
                </div>
            </flux:modal>
        @endcanany
    @endif
</div>
