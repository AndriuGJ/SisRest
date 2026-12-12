<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property string $codigo
 * @property string $tipo_operativo
 * @property string $nombre
 * @property string $descripcion
 * @property bool $activo
 */
class TipoProductoConfiguracion extends Model
{
    protected $table = 'tipos_producto_configuracion';

    protected $fillable = ['codigo', 'tipo_operativo', 'nombre', 'descripcion', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    /** @return HasMany<Producto, $this> */
    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'tipo_producto_configuracion_id');
    }

    public function esBaseSistema(): bool
    {
        return in_array($this->codigo, ['plato', 'bebida', 'reventa', 'combo', 'adicional', 'menu'], true);
    }
}
