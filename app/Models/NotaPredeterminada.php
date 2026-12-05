<?php

namespace App\Models;

use Database\Factories\NotaPredeterminadaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $texto
 * @property bool $activo
 */
class NotaPredeterminada extends Model
{
    /** @use HasFactory<NotaPredeterminadaFactory> */
    use HasFactory;

    protected $table = 'notas_predeterminadas';

    protected $fillable = ['texto', 'activo'];

    /** @return array{activo: string} */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
