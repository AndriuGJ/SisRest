<div class="mx-auto w-full max-w-7xl space-y-5">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading level="1" size="xl">Notas predeterminadas</flux:heading>
            <flux:text class="mt-1">Indicaciones rápidas para los productos en POS.</flux:text>
        </div>
        <flux:button variant="primary" icon="plus" wire:click="editar">Nueva nota</flux:button>
    </header>

    <div class="divide-y divide-zinc-200 overflow-hidden rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @forelse ($notas as $nota)
            <div wire:key="nota-predeterminada-{{ $nota->id }}" class="flex flex-wrap items-center justify-between gap-3 p-4">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="font-medium">{{ $nota->texto }}</span>
                    <x-estado :estado="$nota->activo ? 'activo' : 'inactivo'" size="sm">
                        {{ $nota->activo ? 'Activa' : 'Inactiva' }}
                    </x-estado>
                </div>
                <flux:button size="sm" icon="pencil-square" wire:click="editar({{ $nota->id }})"
                    aria-label="Editar nota {{ $nota->texto }}">Editar</flux:button>
            </div>
        @empty
            <p class="p-4 text-sm text-zinc-500">No hay notas predeterminadas.</p>
        @endforelse
    </div>

    <flux:modal wire:model="showForm" class="w-full md:max-w-md">
        <form wire:submit="guardar" class="space-y-4">
            <flux:heading size="lg">{{ $notaId ? 'Editar nota' : 'Nueva nota' }}</flux:heading>
            <flux:input wire:model="texto" label="Texto de la nota" maxlength="100" />
            <flux:checkbox wire:model="activo" label="Disponible en POS" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button type="button">Cancelar</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">Guardar nota</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
