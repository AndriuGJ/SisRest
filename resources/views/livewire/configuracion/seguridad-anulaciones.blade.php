<div class="mx-auto w-full max-w-7xl space-y-5">

    <header>
        <p class="mb-1 text-xs font-medium uppercase tracking-wide text-zinc-500">
            Configuración del restaurante
        </p>
        <h1 class="text-2xl font-semibold">
            Seguridad de anulaciones
        </h1>
        <p class="mt-1 text-sm text-zinc-500">
            Administra la clave de autorización para las anulaciones del POS.
        </p>
    </header>

    @can('configuracion.sistema')
        <section class="rounded-lg border border-zinc-200 bg-white p-5 dark:border-zinc-700 dark:bg-zinc-900">

            <div class="mb-5 flex items-center justify-between gap-3">
                <div>
                    <h2 class="text-base font-semibold">Clave de autorización</h2>
                    <p class="mt-1 text-xs text-zinc-500">
                        Utilizada para autorizar anulaciones en el POS.
                    </p>
                </div>

                <x-estado
                    :estado="$claveConfigurada ? 'activo' : 'inactivo'"
                    size="sm"
                >
                    {{ $claveConfigurada ? 'Configurada' : 'Sin configurar' }}
                </x-estado>
            </div>

            <form wire:submit="guardarClave" autocomplete="off" class="space-y-4">
                <div class="grid gap-4 md:grid-cols-3">

                    @if ($claveConfigurada)
                        <flux:input
                            type="password"
                            wire:model="claveActual"
                            label="Clave actual"
                            autocomplete="off"
                            required
                        />
                    @endif

                    <flux:input
                        type="password"
                        wire:model="claveNueva"
                        label="Nueva clave"
                        placeholder="6 a 12 dígitos"
                        autocomplete="new-password"
                        maxlength="12"
                        required
                    />

                    <flux:input
                        type="password"
                        wire:model="claveConfirmacion"
                        label="Confirmar nueva clave"
                        autocomplete="new-password"
                        maxlength="12"
                        required
                    />

                </div>

                <flux:error name="claveAutorizacion" />

                <div class="flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-zinc-500">
                        La clave no se mostrará después de guardarla.
                        No compartas la clave con personal no autorizado.
                    </p>

                    <flux:button
                        type="submit"
                        variant="primary"
                        icon="shield-check"
                        wire:loading.attr="disabled"
                        wire:target="guardarClave"
                    >
                        {{ $claveConfigurada ? 'Actualizar clave' : 'Configurar clave' }}
                    </flux:button>
                </div>
            </form>
        </section>
    @endcan

    <flux:button :href="route('configuracion.motivos-anulacion')" wire:navigate>Ver motivos de anulación</flux:button>
</div>
