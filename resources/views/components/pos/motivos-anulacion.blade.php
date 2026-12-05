@props(['motivos', 'grupo' => 'producto', 'model' => 'motivoAnulacionId'])

<fieldset class="space-y-3">
    <legend class="text-sm font-medium">Motivo de la anulación</legend>
    <div class="grid gap-x-5 gap-y-3 sm:grid-cols-2">
        @forelse ($motivos as $opcion)
            <label wire:key="motivo-{{ $grupo }}-{{ $opcion->id }}"
                class="flex cursor-pointer items-start gap-2 text-sm text-slate-700 dark:text-slate-200">
                <input type="radio" name="motivo-{{ $grupo }}" value="{{ $opcion->id }}" wire:model="{{ $model }}"
                    class="mt-0.5 size-4 shrink-0 accent-rose-600 dark:accent-rose-400">
                <span>{{ $opcion->nombre }}</span>
            </label>
        @empty
            <p class="text-sm text-amber-700 dark:text-amber-300">Configura al menos un motivo activo para continuar.</p>
        @endforelse
    </div>
</fieldset>
