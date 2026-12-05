<?php

namespace App\Livewire\Inventario;

use App\Models\Articulo;
use App\Models\Producto;
use App\Models\User;
use App\Services\Inventario\CalculoProduccion;
use App\Services\Inventario\GestionRecetas;
use App\Support\Alertas;
use App\Support\Cantidad;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.app')]
#[Title('Receta')]
class RecetaFormulario extends Component
{
    #[Locked]
    public int $productoId;

    #[Locked]
    public string $version = '';

    public string $rendimiento = '1';

    public string $observaciones = '';

    public bool $activo = true;

    /** @var array<string, array{articuloId: string, cantidad: string}> */
    public array $ingredientes = [];

    public string $buscarIngrediente = '';

    public string $cantidadEntrada = '1';

    #[Locked]
    public ?int $articuloEntradaId = null;

    #[Locked]
    public ?string $ingredienteEditado = null;

    public function mount(Producto $producto): void
    {
        $this->autorizar();
        app(GestionRecetas::class)->comprobarProducto($producto, false);
        $this->productoId = $producto->id;
        if ($receta = $producto->receta) {
            $this->version = GestionRecetas::huella($receta);
            $this->rendimiento = $receta->rendimiento;
            $this->observaciones = $receta->observaciones ?? '';
            $this->activo = $receta->activo;
            foreach ($receta->detalles as $fila) {
                $this->ingredientes['i-'.$fila->id] = ['articuloId' => (string) $fila->articulo_id, 'cantidad' => $fila->cantidad];
            }
        }
    }

    private function autorizar(): void
    {
        Gate::authorize('productos.ver');
        Gate::authorize('recetas.gestionar');
    }

    public function updatedBuscarIngrediente(): void
    {
        $this->articuloEntradaId = null;
        $this->resetValidation('articuloEntradaId');
    }

    public function seleccionarIngrediente(int $id): void
    {
        $this->autorizar();
        $articulo = Articulo::whereKeyNot(Producto::findOrFail($this->productoId)->articulo_id)->findOrFail($id);
        $this->articuloEntradaId = $articulo->id;
        $this->buscarIngrediente = $articulo->nombre;
        $this->resetValidation('articuloEntradaId');
    }

    public function addIngredient(): void
    {
        $this->autorizar();
        $this->resetValidation();
        $articulo = Articulo::with('unidadMedida')->find($this->articuloEntradaId);
        if ($articulo === null || $articulo->id === Producto::findOrFail($this->productoId)->articulo_id
            || ($this->activo && (! $articulo->activo || ! $articulo->unidadMedida->activo))) {
            throw ValidationException::withMessages(['articuloEntradaId' => 'Selecciona un ingrediente válido. Para una receta activa, el artículo y su unidad deben estar activos.']);
        }
        if ($this->ingredienteEditado === null && count($this->ingredientes) >= 50) {
            throw ValidationException::withMessages(['ingredientes' => 'Puedes agregar hasta 50 ingredientes por receta.']);
        }
        foreach ($this->ingredientes as $clave => $fila) {
            if ($clave !== $this->ingredienteEditado && (int) $fila['articuloId'] === $articulo->id) {
                throw ValidationException::withMessages(['articuloEntradaId' => 'Este ingrediente ya está en la receta. Edita su cantidad en la tabla.']);
            }
        }
        $cantidad = CalculoProduccion::cantidad(trim($this->cantidadEntrada), 'cantidadEntrada');
        $this->ingredientes[$this->ingredienteEditado ?? 'n-'.Str::uuid()] = ['articuloId' => (string) $articulo->id, 'cantidad' => $cantidad];
        $this->limpiarEntrada();
    }

    public function cambiarCantidadEntrada(int $paso): void
    {
        $this->autorizar();
        abort_unless(in_array($paso, [-1, 1], true), 422);
        $cantidad = CalculoProduccion::cantidad(trim($this->cantidadEntrada), 'cantidadEntrada', positiva: false);
        if ($paso === -1 && bccomp($cantidad, '1', 4) <= 0) {
            return;
        }

        $this->cantidadEntrada = Cantidad::mostrar(CalculoProduccion::cantidad(bcadd($cantidad, (string) $paso, 4), 'cantidadEntrada'));
        $this->resetValidation('cantidadEntrada');
    }

    public function editarIngrediente(string $clave): void
    {
        $this->autorizar();
        abort_unless(isset($this->ingredientes[$clave]), 404);
        $fila = $this->ingredientes[$clave];
        $this->ingredienteEditado = $clave;
        $this->articuloEntradaId = (int) $fila['articuloId'];
        $this->buscarIngrediente = Articulo::find($this->articuloEntradaId)?->nombre ?? '';
        $this->cantidadEntrada = Cantidad::mostrar($fila['cantidad']);
        $this->resetValidation();
    }

    public function limpiarEntrada(): void
    {
        $this->autorizar();
        $this->reset('buscarIngrediente', 'cantidadEntrada', 'articuloEntradaId', 'ingredienteEditado');
        $this->resetValidation();
    }

    public function removeIngredient(string $clave): void
    {
        $this->autorizar();
        unset($this->ingredientes[$clave]);
        if ($clave === $this->ingredienteEditado) {
            $this->limpiarEntrada();
        }
    }

    public function save(GestionRecetas $gestion): void
    {
        $this->autorizar();
        if ($this->entradaPendiente()) {
            throw ValidationException::withMessages(['ingredientes' => 'Agrega, aplica o limpia el ingrediente en captura antes de guardar la receta.']);
        }
        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        $gestion->guardar($actor, $this->productoId, $this->rendimiento, $this->observaciones, $this->activo, $this->ingredientes, $this->version);
        Alertas::flash('Receta guardada. No se modificaron las existencias.');
        $this->redirectRoute('productos.index', navigate: true);
    }

    private function entradaPendiente(): bool
    {
        return $this->ingredienteEditado !== null || $this->articuloEntradaId !== null
            || trim($this->buscarIngrediente) !== '' || $this->cantidadEntrada !== '1';
    }

    public function render(): View
    {
        $this->autorizar();
        $producto = Producto::query()->with('articulo.unidadMedida')->findOrFail($this->productoId);
        $busqueda = trim($this->buscarIngrediente);
        $articulos = Articulo::with('unidadMedida')
            ->whereKey([...array_column($this->ingredientes, 'articuloId'), $this->articuloEntradaId])
            ->get()->keyBy('id');

        return view('livewire.inventario.receta-formulario', [
            'producto' => $producto,
            'articulos' => $articulos,
            'articuloEntrada' => $articulos->get($this->articuloEntradaId ?? 0),
            'entradaPendiente' => $this->entradaPendiente(),
            'resultados' => $busqueda !== '' && $this->articuloEntradaId === null
                ? Articulo::with('unidadMedida')->whereKeyNot($producto->articulo_id)
                    ->when($this->activo, fn ($query) => $query->where('activo', true)->whereRelation('unidadMedida', 'activo', true))
                    ->where(fn ($query) => $query->whereLike('nombre', '%'.$busqueda.'%')->orWhereLike('codigo', '%'.$busqueda.'%'))
                    ->orderBy('nombre')->limit(15)->get()
                : collect(),
        ]);
    }
}
