<?php

use App\Enums\TipoArticulo;
use App\Models\Articulo;
use App\Models\UnidadMedida;
use Database\Seeders\CatalogosSeeder;
use Database\Seeders\InsumosRestauranteSeeder;

test('carga los insumos del restaurante una vez y conserva los insumos existentes', function () {
    $this->seed(CatalogosSeeder::class);
    $pollo = Articulo::create([
        'codigo' => 'POLLO-PROPIO',
        'nombre' => 'Pollo',
        'tipo' => TipoArticulo::INSUMO,
        'unidad_medida_id' => UnidadMedida::where('codigo', 'kg')->firstOrFail()->id,
        'stock_actual' => '5',
        'costo_promedio' => '9',
    ]);

    $this->seed(InsumosRestauranteSeeder::class);
    $this->seed(InsumosRestauranteSeeder::class);

    $insumos = Articulo::with('unidadMedida')->where('tipo', TipoArticulo::INSUMO->value)->get()->keyBy('nombre');
    expect($insumos)->toHaveCount(59)
        ->and($insumos['Arroz']->unidadMedida->codigo)->toBe('g')
        ->and($insumos['Vino blanco']->unidadMedida->codigo)->toBe('ml')
        ->and($insumos['Huevos']->unidadMedida->codigo)->toBe('und')
        ->and($insumos['Pollo']->id)->toBe($pollo->id)
        ->and($insumos['Pollo']->unidadMedida->codigo)->toBe('kg')
        ->and($insumos['Pollo']->stock_actual)->toBe('5.0000')
        ->and($insumos['Pollo']->costo_promedio)->toBe('9.000000')
        ->and($insumos['Arroz']->stock_actual)->toBe('0.0000');
    $this->assertDatabaseCount('articulos', 59);
});
