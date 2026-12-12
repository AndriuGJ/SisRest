<div class="mx-auto w-full max-w-7xl space-y-5">
    <header>
        <p class="mb-1 text-xs font-medium uppercase tracking-wide text-zinc-500">Configuración del restaurante</p>
        <h1 class="text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">Tipos de producto</h1>
        <p class="mt-1 text-sm text-zinc-500">Crea y administra los tipos que usarás para identificar tus productos.</p>
    </header>
    <div class="flex justify-end"><flux:button variant="primary" icon="plus" wire:click="newRecord">Nuevo tipo de producto</flux:button></div>
    <section class="overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <caption class="sr-only">Tipos de producto configurables</caption>
                <thead class="border-b border-zinc-200 bg-zinc-50 text-xs text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/60"><tr><th class="px-4 py-3">Tipo</th><th class="px-4 py-3">Descripción</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3 text-right">Acciones</th></tr></thead>
                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($tipos as $tipo)
                        <tr wire:key="tipo-producto-{{ $tipo->id }}">
                            <td class="px-4 py-3"><p class="font-medium text-zinc-900 dark:text-white">{{ $tipo->nombre }}</p><p class="mt-0.5 text-xs text-zinc-500">{{ $tipo->codigo }}</p></td>
                            <td class="px-4 py-3 text-zinc-500">{{ $tipo->descripcion ?: '—' }}</td>
                            <td class="px-4 py-3"><x-estado :estado="$tipo->activo ? 'activo' : 'inactivo'" size="sm">{{ $tipo->activo ? 'Disponible' : 'Deshabilitado' }}</x-estado></td>
                            <td class="px-4 py-3 text-right"><flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editRecord({{ $tipo->id }})" aria-label="Editar tipo {{ $tipo->nombre }}" title="Editar" /><flux:button size="sm" variant="ghost" icon="trash" wire:click="requestDelete({{ $tipo->id }})" :disabled="$tipo->esBaseSistema() || $tipo->productos_count > 0" aria-label="Eliminar tipo {{ $tipo->nombre }}" :title="$tipo->esBaseSistema() ? 'Tipo base del sistema' : ($tipo->productos_count > 0 ? 'Tiene productos asociados' : 'Eliminar')" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    <p class="text-xs text-zinc-500">Puedes eliminar tipos personalizados sin productos asociados. Los tipos base del sistema y los tipos usados por productos deben desactivarse en lugar de eliminarse.</p>
    <flux:modal wire:model.self="showForm" name="tipo-producto-formulario" class="w-full md:min-w-[30rem]" :dismissible="false">
        <form wire:submit="save" class="space-y-5">
            <div class="pr-6"><flux:heading size="lg">{{ $tipoId ? 'Editar tipo de producto' : 'Nuevo tipo de producto' }}</flux:heading><flux:text class="mt-1">Asigna un nombre para identificar esta clase de producto.</flux:text></div>
            <flux:input wire:model="nombre" label="Nombre visible" maxlength="60" required />
            <flux:textarea wire:model="descripcion" label="Descripción" rows="2" maxlength="255" />
            <flux:checkbox wire:model="activo" label="Disponible al registrar productos" />
            <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700"><flux:button type="button" wire:click="$set('showForm', false)">Cancelar</flux:button><flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Guardar cambios</flux:button></div>
        </form>
    </flux:modal>
</div>
