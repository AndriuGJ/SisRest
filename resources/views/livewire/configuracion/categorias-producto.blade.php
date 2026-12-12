<div class="mx-auto w-full max-w-7xl space-y-5">
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div><p class="mb-1 text-xs font-medium uppercase tracking-wide text-zinc-500">Configuración del restaurante</p><h1 class="text-2xl font-semibold tracking-tight text-zinc-900 dark:text-white">Categorías de producto</h1><p class="mt-1 text-sm text-zinc-500">Agrupa productos para encontrarlos y organizarlos en el inventario.</p></div>
        <flux:button variant="primary" icon="plus" wire:click="newRecord">Nueva categoría</flux:button>
    </header>
    <section class="overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
        <div class="overflow-x-auto"><table class="w-full text-left text-sm">
            <caption class="sr-only">Categorías de productos</caption>
            <thead class="border-b border-zinc-200 bg-zinc-50 text-xs text-zinc-500 dark:border-zinc-700 dark:bg-zinc-800/60"><tr><th class="px-4 py-3">Categoría</th><th class="px-4 py-3">Orden</th><th class="px-4 py-3">Productos</th><th class="px-4 py-3">Estado</th><th class="px-4 py-3 text-right">Acciones</th></tr></thead>
            <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse ($categorias as $categoria)
                    <tr wire:key="categoria-producto-{{ $categoria->id }}"><td class="px-4 py-3 font-medium text-zinc-900 dark:text-white">{{ $categoria->nombre }}</td><td class="px-4 py-3 text-zinc-500">{{ $categoria->orden }}</td><td class="px-4 py-3 text-zinc-500">{{ $categoria->productos_count }}</td><td class="px-4 py-3"><x-estado :estado="$categoria->activo ? 'activo' : 'inactivo'" size="sm">{{ $categoria->activo ? 'Activa' : 'Inactiva' }}</x-estado></td><td class="px-4 py-3 text-right"><flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editRecord({{ $categoria->id }})" aria-label="Editar categoría {{ $categoria->nombre }}" title="Editar" /><flux:button size="sm" variant="ghost" icon="trash" wire:click="requestDelete({{ $categoria->id }})" :disabled="$categoria->productos_count > 0" aria-label="Eliminar categoría {{ $categoria->nombre }}" :title="$categoria->productos_count > 0 ? 'Tiene productos asociados' : 'Eliminar'" /></td></tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-12 text-center text-sm text-zinc-500">No hay categorías registradas.</td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>
    <p class="text-xs text-zinc-500">Puedes eliminar categorías sin productos asociados. Las categorías usadas por productos deben desactivarse en lugar de eliminarse.</p>
    <flux:modal wire:model.self="showForm" name="categoria-producto-formulario" class="w-full md:min-w-[30rem]" :dismissible="false">
        <form wire:submit="save" class="space-y-5">
            <div class="pr-6"><flux:heading size="lg">{{ $categoriaId ? 'Editar categoría' : 'Nueva categoría' }}</flux:heading><flux:text class="mt-1">Define el nombre, el orden y si estará disponible.</flux:text></div>
            <flux:input wire:model="nombre" label="Nombre" placeholder="Ej. Postres" maxlength="100" required />
            <flux:input wire:model="orden" label="Orden" type="number" min="0" max="65535" required />
            <flux:checkbox wire:model="activo" label="Categoría activa" />
            <flux:error name="activo" />
            <div class="flex justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700"><flux:button type="button" wire:click="$set('showForm', false)">Cancelar</flux:button><flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="save">Guardar categoría</flux:button></div>
        </form>
    </flux:modal>
</div>
