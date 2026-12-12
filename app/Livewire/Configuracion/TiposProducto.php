<?php

namespace App\Livewire\Configuracion;

use App\Concerns\ConAlertas;
use App\Models\TipoProductoConfiguracion;
use App\Models\User;
use App\Services\Configuracion\GestionTiposProducto;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Tipos de producto')]
class TiposProducto extends Component
{
    use ConAlertas;

    #[Locked]
    public ?int $tipoId = null;

    #[Locked]
    public ?int $deleteId = null;

    public bool $showForm = false;

    public string $nombre = '';

    public string $descripcion = '';

    public bool $activo = true;

    public function mount(): void
    {
        Gate::authorize('configuracion.restaurante');
    }

    public function editRecord(int $id): void
    {
        Gate::authorize('configuracion.restaurante');
        $tipo = TipoProductoConfiguracion::query()->findOrFail($id);
        $this->resetValidation();
        $this->tipoId = $tipo->id;
        $this->nombre = $tipo->nombre;
        $this->descripcion = $tipo->descripcion;
        $this->activo = $tipo->activo;
        $this->showForm = true;
    }

    public function newRecord(): void
    {
        Gate::authorize('configuracion.restaurante');
        $this->resetValidation();
        $this->reset('tipoId', 'nombre', 'descripcion', 'activo');
        $this->activo = true;
        $this->showForm = true;
    }

    public function save(GestionTiposProducto $gestion): void
    {
        Gate::authorize('configuracion.restaurante');
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);

        $gestion->guardar($actor, $this->tipoId, [
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'activo' => $this->activo,
        ]);

        $this->showForm = false;
        $this->notificar($this->tipoId ? 'Tipo de producto actualizado.' : 'Tipo de producto creado.');
        $this->tipoId = null;
    }

    public function requestDelete(int $id): void
    {
        Gate::authorize('configuracion.restaurante');
        $tipo = TipoProductoConfiguracion::query()->findOrFail($id);
        $this->deleteId = $tipo->id;
        $this->confirmar('Eliminar tipo de producto', 'Se eliminará "'.$tipo->nombre.'" permanentemente.', 'confirmDelete', 'Eliminar', peligro: true);
    }

    public function confirmDelete(GestionTiposProducto $gestion): void
    {
        Gate::authorize('configuracion.restaurante');
        abort_if($this->deleteId === null, 404);
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);

        try {
            $gestion->eliminar($actor, $this->deleteId);
        } catch (ValidationException $exception) {
            $this->notificar($exception->validator->errors()->first(), 'error');
            $this->deleteId = null;

            return;
        }

        $this->deleteId = null;
        $this->notificar('Tipo de producto eliminado.');
    }

    public function render(): View
    {
        Gate::authorize('configuracion.restaurante');

        return view('livewire.configuracion.tipos-producto', [
            'tipos' => TipoProductoConfiguracion::query()->withCount('productos')->orderBy('id')->get(),
        ]);
    }
}
