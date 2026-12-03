<?php

namespace App\Livewire\Compras;

use App\Models\Articulo;
use App\Models\Compra;
use App\Models\Proveedor;
use App\Models\TipoComprobante;
use App\Models\User;
use App\Services\Compras\GestionCompras;
use App\Support\Alertas;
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
#[Title('Registrar compra')]
class CompraFormulario extends Component
{
    #[Locked]
    public ?int $compraId = null;

    #[Locked]
    public string $clave = '';

    #[Locked]
    public string $version = '';

    public string $proveedorId = '';

    public string $tipoId = '';

    public string $serie = '';

    public string $numero = '';

    public string $fecha = '';

    public string $vencimiento = '';

    public string $condicion = 'contado';

    public string $observaciones = '';

    /** @var array<string,array{articuloId:string,presentacionId:string,cantidad:string,costo:string,descuento:string,impuestos:string}> */
    public array $filas = [];

    private const array EntradaVacia = ['articuloId' => '', 'presentacionId' => '', 'cantidad' => '1', 'costo' => '', 'descuento' => '0', 'impuestos' => '0'];

    /** @var array{articuloId:string,presentacionId:string,cantidad:string,costo:string,descuento:string,impuestos:string} */
    public array $entrada = self::EntradaVacia;

    public string $buscarArticulo = '';

    #[Locked]
    public ?string $filaEditada = null;

    public bool $mostrarAjustes = false;

    public function mount(?Compra $compra = null): void
    {
        $this->autorizar();
        $this->clave = (string) Str::uuid();
        $this->fecha = now()->format('Y-m-d');
        $this->tipoId = (string) (TipoComprobante::where('codigo', '00')->value('id') ?? '');
        if ($compra?->exists) {
            abort_unless($compra->estado->value === 'borrador', 403);
            abort_unless($compra->usuario_id === Auth::id() || Gate::allows('compras.confirmar'), 403);
            $this->compraId = $compra->id;
            $this->clave = $compra->clave_registro ?? $this->clave;
            $this->version = GestionCompras::huella($compra);
            $this->proveedorId = (string) $compra->proveedor_id;
            $this->tipoId = (string) $compra->tipo_comprobante_id;
            $this->serie = $compra->serie ?? '';
            $this->numero = $compra->numero ?? '';
            $this->fecha = $compra->fecha->format('Y-m-d');
            $this->vencimiento = $compra->fecha_vencimiento?->format('Y-m-d') ?? '';
            $this->condicion = $compra->condicion_pago->value;
            $this->observaciones = $compra->observaciones ?? '';
            foreach ($compra->detalles as $detalle) {
                $this->filas['d-'.$detalle->id] = ['articuloId' => (string) $detalle->articulo_id, 'presentacionId' => (string) ($detalle->presentacion_articulo_id ?? ''),
                    'cantidad' => $detalle->cantidad, 'costo' => $detalle->costo_unitario, 'descuento' => $detalle->descuento, 'impuestos' => $detalle->impuestos];
            }
        }
    }

    private function autorizar(): void
    {
        Gate::authorize('compras.ver');
        Gate::authorize('compras.crear');
    }

    public function updatedBuscarArticulo(): void
    {
        $this->entrada['articuloId'] = $this->entrada['presentacionId'] = '';
    }

    public function seleccionarArticulo(int $id): void
    {
        $this->autorizar();
        $articulo = Articulo::whereIn('tipo', ['insumo', 'reventa'])->where('activo', true)->findOrFail($id);
        $this->entrada['articuloId'] = (string) $articulo->id;
        $this->entrada['presentacionId'] = '';
        $this->buscarArticulo = $articulo->nombre;
        $this->resetValidation('entrada.articuloId');
    }

    public function agregarArticulo(GestionCompras $gestion): void
    {
        $this->autorizar();
        $this->resetValidation();
        $this->validate([
            'entrada' => ['required', 'array:articuloId,presentacionId,cantidad,costo,descuento,impuestos'],
            'entrada.articuloId' => ['required', 'integer', 'exists:articulos,id'],
            'entrada.presentacionId' => ['present', 'nullable', 'integer'],
            'entrada.cantidad' => ['required', 'string', 'max:25'],
            'entrada.costo' => ['required', 'string', 'max:25'],
            'entrada.descuento' => ['required', 'string', 'max:25'],
            'entrada.impuestos' => ['required', 'string', 'max:25'],
        ], attributes: [
            'entrada.articuloId' => 'artículo', 'entrada.presentacionId' => 'presentación',
            'entrada.cantidad' => 'cantidad', 'entrada.costo' => 'precio por presentación',
            'entrada.descuento' => 'descuento', 'entrada.impuestos' => 'impuesto incluido',
        ]);

        if ($this->filaEditada === null && count($this->filas) >= 50) {
            throw ValidationException::withMessages(['filas' => 'Puedes agregar hasta 50 artículos por compra.']);
        }
        foreach ($this->filas as $clave => $fila) {
            if ($clave !== $this->filaEditada && (int) $fila['articuloId'] === (int) $this->entrada['articuloId']) {
                throw ValidationException::withMessages(['entrada.articuloId' => 'Este artículo ya está en la compra. Edita su línea en la tabla.']);
            }
        }
        $gestion->calcularFila($this->entrada, 'entrada');
        $this->filas[$this->filaEditada ?? 'n-'.Str::uuid()] = $this->entrada;
        $this->limpiarEntrada();
    }

    public function editarFila(string $clave): void
    {
        $this->autorizar();
        abort_unless(isset($this->filas[$clave]), 404);
        $this->limpiarEntrada();
        $this->filaEditada = $clave;
        $this->entrada = $this->filas[$clave];
        $this->buscarArticulo = Articulo::find($this->entrada['articuloId'])?->nombre ?? '';
        $this->mostrarAjustes = (float) $this->entrada['descuento'] > 0 || (float) $this->entrada['impuestos'] > 0;
    }

    public function limpiarEntrada(): void
    {
        $this->reset('entrada', 'buscarArticulo', 'filaEditada', 'mostrarAjustes');
        $this->resetValidation();
    }

    public function removeRow(string $clave): void
    {
        $this->autorizar();
        unset($this->filas[$clave]);
        if ($clave === $this->filaEditada) {
            $this->limpiarEntrada();
        }
    }

    public function save(GestionCompras $gestion): void
    {
        $this->autorizar();
        if ($this->entradaPendiente()) {
            throw ValidationException::withMessages(['filas' => 'Aplica o cancela la línea en edición antes de guardar el borrador.']);
        }

        $actor = Auth::user();
        abort_unless($actor instanceof User, 403);
        $compra = $gestion->guardar($actor, $this->compraId, $this->clave, ['proveedorId' => $this->proveedorId, 'tipoId' => $this->tipoId,
            'serie' => $this->serie, 'numero' => $this->numero, 'fecha' => $this->fecha, 'vencimiento' => $this->vencimiento,
            'condicion' => $this->condicion, 'observaciones' => $this->observaciones], $this->filas, $this->version);
        Alertas::flash('Borrador guardado. Confirma la compra para ingresar las existencias.');
        $this->redirectRoute('compras.ver', $compra, navigate: true);
    }

    private function entradaPendiente(): bool
    {
        return $this->filaEditada !== null || trim($this->buscarArticulo) !== '' || $this->entrada !== self::EntradaVacia;
    }

    public function render(): View
    {
        $this->autorizar();

        $buscar = trim(mb_substr($this->buscarArticulo, 0, 100));
        $articulos = Articulo::with(['unidadMedida', 'presentaciones'])
            ->whereKey(array_filter([...array_column($this->filas, 'articuloId'), $this->entrada['articuloId']], ctype_digit(...)))
            ->get()->keyBy('id');

        return view('livewire.compras.compra-formulario', [
            'resultados' => $buscar !== '' && $this->entrada['articuloId'] === ''
                ? Articulo::whereIn('tipo', ['insumo', 'reventa'])->where('activo', true)
                    ->where(fn ($query) => $query->where('nombre', 'like', '%'.$buscar.'%')->orWhere('codigo', 'like', '%'.$buscar.'%'))
                    ->orderBy('nombre')->limit(10)->get()
                : collect(),
            'proveedores' => Proveedor::orderBy('nombre')->get(),
            'tipos' => TipoComprobante::whereIn('codigo', ['00', '01', '03'])->where('activo', true)->get(),
            'entradaPendiente' => $this->entradaPendiente(),
            'articulos' => $articulos,
            'articuloEntrada' => $articulos->get((int) $this->entrada['articuloId']),
        ]);
    }
}
