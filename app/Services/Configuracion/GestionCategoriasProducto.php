<?php

namespace App\Services\Configuracion;

use App\Models\CategoriaProducto;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GestionCategoriasProducto
{
    /** @param array{nombre: string, orden: int|string, activo: bool} $datos */
    public function guardar(User $actor, ?int $id, array $datos): CategoriaProducto
    {
        $categoria = $id ? CategoriaProducto::query()->findOrFail($id) : new CategoriaProducto;
        $validado = Validator::make($datos, [
            'nombre' => ['required', 'string', 'max:100', Rule::unique('categorias_producto', 'nombre')->ignore($id)],
            'orden' => ['required', 'integer', 'min:0', 'max:65535'],
            'activo' => ['required', 'boolean'],
        ], [], ['nombre' => 'nombre', 'orden' => 'orden'])->validate();

        if ($id && $categoria->activo && ! $validado['activo'] && Producto::query()->where('categoria_producto_id', $id)->where('activo', true)->exists()) {
            throw ValidationException::withMessages(['activo' => 'No se puede desactivar una categoría que tiene productos activos.']);
        }

        $categoria->fill($validado)->save();
        activity()->causedBy($actor)->performedOn($categoria)->event('categoria_producto_configurada')
            ->withProperties(['nombre' => $categoria->nombre, 'activo' => $categoria->activo])
            ->log($id ? 'Categoría de producto actualizada' : 'Categoría de producto creada');

        return $categoria;
    }

    public function eliminar(User $actor, int $id): void
    {
        $categoria = CategoriaProducto::query()->findOrFail($id);
        if ($categoria->productos()->exists()) {
            throw ValidationException::withMessages(['categoria' => 'No se puede eliminar porque hay productos asociados.']);
        }

        activity()->causedBy($actor)->performedOn($categoria)->event('categoria_producto_eliminada')
            ->withProperties(['nombre' => $categoria->nombre])->log('Categoría de producto eliminada');
        $categoria->delete();
    }
}
