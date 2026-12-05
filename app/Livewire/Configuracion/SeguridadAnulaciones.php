<?php

namespace App\Livewire\Configuracion;

use App\Concerns\ConAlertas;
use App\Models\ConfiguracionAnulacion;
use App\Models\User;
use App\Services\Pos\SeguridadAnulaciones as ServicioSeguridad;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Seguridad de anulaciones')]
class SeguridadAnulaciones extends Component
{
    use ConAlertas;

    public string $claveActual = '';

    public string $claveNueva = '';

    public string $claveConfirmacion = '';

    public function mount(): void
    {
        Gate::authorize('configuracion.restaurante');
    }

    private function actor(): User
    {
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);

        return $actor;
    }

    private function claveConfigurada(): bool
    {
        return ConfiguracionAnulacion::query()
            ->where('singleton', 1)
            ->whereNotNull('clave_hash')
            ->exists();
    }

    public function guardarClave(ServicioSeguridad $seguridad): void
    {
        Gate::authorize('configuracion.sistema');

        $this->validate([
            'claveNueva' => [
                'required',
                'regex:/^[0-9]{6,12}$/',
            ],
            'claveConfirmacion' => [
                'required',
                'same:claveNueva',
            ],
            'claveActual' => [
                $this->claveConfigurada() ? 'required' : 'nullable',
                'string',
            ],
        ]);

        try {
            $seguridad->guardarClave(
                $this->actor(),
                $this->claveNueva,
                $this->claveActual
            );
        } catch (ValidationException $e) {
            $this->addError(
                'claveActual',
                $e->validator->errors()->first()
            );

            return;
        }

        $this->reset(
            'claveActual',
            'claveNueva',
            'claveConfirmacion'
        );

        $this->notificar('Clave de anulaciones guardada correctamente.');
    }

    public function render(): View
    {
        Gate::authorize('configuracion.restaurante');

        return view('livewire.configuracion.seguridad-anulaciones', [
            'claveConfigurada' => $this->claveConfigurada(),
        ]);
    }
}
