<?php

namespace App\Services\Configuracion;

use App\Enums\TipoProducto;
use App\Models\TipoProductoConfiguracion;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GestionTiposProducto
{
    /** @param array{nombre: string, descripcion: string, activo: bool} $datos */
    public function guardar(User $actor, ?int $id, array $datos): TipoProductoConfiguracion
    {
        $tipo = $id ? TipoProductoConfiguracion::query()->findOrFail($id) : new TipoProductoConfiguracion;
        $reglas = [
            'nombre' => ['required', 'string', 'max:60', Rule::unique('tipos_producto_configuracion', 'nombre')->ignore($id)],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'activo' => ['required', 'boolean'],
        ];
        $validado = Validator::make($datos, $reglas, [], ['nombre' => 'nombre', 'descripcion' => 'descripción'])->validate();

        if (! $id) {
            $codigoBase = Str::limit(Str::slug($validado['nombre']) ?: 'tipo', 24, '');
            $codigo = $codigoBase;
            $sufijo = 2;
            while (TipoProductoConfiguracion::query()->where('codigo', $codigo)->exists()) {
                $codigo = $codigoBase.'-'.$sufijo++;
            }
            $tipo->codigo = $codigo;
            $tipo->tipo_operativo = TipoProducto::BEBIDA->value;
        }

        $tipo->fill(['nombre' => $validado['nombre'], 'descripcion' => trim($validado['descripcion'] ?? ''), 'activo' => $validado['activo']])->save();
        activity()->causedBy($actor)->performedOn($tipo)->event('tipo_producto_configurado')
            ->withProperties(['codigo' => $tipo->codigo, 'activo' => $tipo->activo])
            ->log($id ? 'Tipo de producto actualizado' : 'Tipo de producto creado');

        return $tipo;
    }

    public function eliminar(User $actor, int $id): void
    {
        $tipo = TipoProductoConfiguracion::query()->findOrFail($id);
        if ($tipo->esBaseSistema()) {
            throw ValidationException::withMessages(['tipo' => 'Los tipos base del sistema no se pueden eliminar. Puedes deshabilitarlos.']);
        }
        if ($tipo->productos()->exists()) {
            throw ValidationException::withMessages(['tipo' => 'No se puede eliminar porque hay productos asociados.']);
        }

        activity()->causedBy($actor)->performedOn($tipo)->event('tipo_producto_eliminado')
            ->withProperties(['codigo' => $tipo->codigo, 'nombre' => $tipo->nombre])->log('Tipo de producto eliminado');
        $tipo->delete();
    }
}
