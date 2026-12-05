<?php

namespace App\Livewire\Configuracion;

use App\Concerns\ConAlertas;
use App\Models\NotaPredeterminada;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Notas predeterminadas')]
class NotasPredeterminadas extends Component
{
    use ConAlertas;

    #[Locked]
    public ?int $notaId = null;

    public bool $showForm = false;

    public string $texto = '';

    public bool $activo = true;

    public function editar(?int $id = null): void
    {
        Gate::authorize('configuracion.restaurante');
        $nota = $id === null ? null : NotaPredeterminada::findOrFail($id);
        $this->resetValidation();
        $this->notaId = $nota?->id;
        $this->texto = $nota?->texto ?? '';
        $this->activo = $nota?->activo ?? true;
        $this->showForm = true;
    }

    public function guardar(): void
    {
        Gate::authorize('configuracion.restaurante');
        $nota = $this->notaId === null ? new NotaPredeterminada : NotaPredeterminada::findOrFail($this->notaId);
        $this->texto = trim($this->texto);
        $datos = $this->validate([
            'texto' => ['required', 'string', 'max:100', Rule::unique(NotaPredeterminada::class)->ignore($nota)],
            'activo' => ['boolean'],
        ]);

        try {
            $nota->fill($datos)->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'texto' => __('validation.unique', ['attribute' => __('validation.attributes.texto')]),
            ]);
        }

        $this->resetValidation();
        $this->showForm = false;
        $this->notificar('Nota predeterminada guardada.');
    }

    public function render(): View
    {
        Gate::authorize('configuracion.restaurante');

        return view('livewire.configuracion.notas-predeterminadas', [
            'notas' => NotaPredeterminada::orderBy('texto')->get(),
        ]);
    }
}
