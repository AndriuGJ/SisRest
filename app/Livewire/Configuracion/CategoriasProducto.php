<?php

namespace App\Livewire\Configuracion;

use App\Concerns\ConAlertas;
use App\Models\CategoriaProducto;
use App\Models\User;
use App\Services\Configuracion\GestionCategoriasProducto;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Categorías de producto')]
class CategoriasProducto extends Component
{
    use ConAlertas;

    #[Locked]
    public ?int $categoriaId = null;

    #[Locked]
    public ?int $deleteId = null;

    public bool $showForm = false;

    public string $nombre = '';

    public string $orden = '0';

    public bool $activo = true;

    public function mount(): void
    {
        Gate::authorize('configuracion.restaurante');
    }

    public function newRecord(): void
    {
        Gate::authorize('configuracion.restaurante');
        $this->resetValidation();
        $this->reset('categoriaId', 'nombre', 'orden', 'activo');
        $this->orden = '0';
        $this->activo = true;
        $this->showForm = true;
    }

    public function editRecord(int $id): void
    {
        Gate::authorize('configuracion.restaurante');
        $categoria = CategoriaProducto::query()->findOrFail($id);
        $this->resetValidation();
        $this->categoriaId = $categoria->id;
        $this->nombre = $categoria->nombre;
        $this->orden = (string) $categoria->orden;
        $this->activo = $categoria->activo;
        $this->showForm = true;
    }

    public function save(GestionCategoriasProducto $gestion): void
    {
        Gate::authorize('configuracion.restaurante');
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);

        try {
            $gestion->guardar($actor, $this->categoriaId, [
                'nombre' => $this->nombre,
                'orden' => $this->orden,
                'activo' => $this->activo,
            ]);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->errors());

            return;
        }

        $creada = $this->categoriaId === null;
        $this->showForm = false;
        $this->categoriaId = null;
        $this->notificar($creada ? 'Categoría creada.' : 'Categoría actualizada.');
    }

    public function requestDelete(int $id): void
    {
        Gate::authorize('configuracion.restaurante');
        $categoria = CategoriaProducto::query()->findOrFail($id);
        $this->deleteId = $categoria->id;
        $this->confirmar('Eliminar categoría', 'Se eliminará "'.$categoria->nombre.'" permanentemente.', 'confirmDelete', 'Eliminar', peligro: true);
    }

    public function confirmDelete(GestionCategoriasProducto $gestion): void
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
        $this->notificar('Categoría eliminada.');
    }

    public function render(): View
    {
        Gate::authorize('configuracion.restaurante');

        return view('livewire.configuracion.categorias-producto', [
            'categorias' => CategoriaProducto::query()->withCount('productos')->orderBy('orden')->orderBy('nombre')->get(),
        ]);
    }
}
