<?php

namespace Database\Seeders;

use App\Enums\TipoArticulo;
use App\Models\Articulo;
use App\Models\UnidadMedida;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

class InsumosRestauranteSeeder extends Seeder
{
    public function run(): void
    {
        $insumos = [
            'klg' => [
                'Pollo',
                'Gallina',
                'Carne de res',
                'Carne de cerdo',
                'Pescado',
                'Langostinos',
                'Calamar',
                'Pota',
                'Choros',
                'Camarones',
                'Arroz',
                'Fideos',
                'Papa blanca',
                'Papa amarilla',
                'Papa seca',
                'Quinua',
                'Maíz pelado',
                'Maíz morado',
                'Pallares',
                'Frejoles',
                'Habas',
                'Harina',
                'Azúcar',
                'Galletas',
                'Pan de molde',
                'Maní',
                'Pecanas',
                'Pasas',
                'Guindones',
                'Orejones',
                'Huesillos',
                'Queso fresco',
                'Queso parmesano',
                'Mantequilla',
                'Mayonesa',
                'Mostaza',
                'Ketchup',
                'Palta',
                'Limón',
                'Tomate',
                'Cebolla roja',
                'Choclo',
                'Arvejas',
                'Zanahoria',
                'Zapallo',
                'Camote',
                'Yuca',
                'Piña',
                'Manzana',
                'Membrillo',
                'Durazno',
                'Plátano',
            ],
            'ml' => [
                'Leche evaporada',
                'Leche condensada',
                'Sillao (salsa de soya)',
                'Salsa de ostión',
                'Vinagres',
                'Vino blanco',
            ],
            'und' => ['Huevos'],
        ];

        DB::transaction(function () use ($insumos): void {
            $unidades = UnidadMedida::query()->whereIn('codigo', array_keys($insumos))->pluck('id', 'codigo');
            if ($unidades->count() !== count($insumos)) {
                throw new RuntimeException('Carga los catálogos de unidades antes de ejecutar el seeder de insumos.');
            }

            foreach ($insumos as $unidad => $nombres) {
                foreach ($nombres as $nombre) {
                    if (Articulo::query()->where('tipo', TipoArticulo::INSUMO->value)->where('nombre', $nombre)->exists()) {
                        continue;
                    }

                    Articulo::firstOrCreate(['codigo' => 'INS-'.Str::upper(Str::slug($nombre))], [
                        'nombre' => $nombre,
                        'tipo' => TipoArticulo::INSUMO,
                        'unidad_medida_id' => $unidades[$unidad],
                    ]);
                }
            }
        });
    }
}
