<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NotaPredeterminadaSeeder extends Seeder
{
    public function run(): void
    {
        $ahora = now();
        DB::table('notas_predeterminadas')->insertOrIgnore(
            array_map(fn (string $texto): array => [
                'texto' => $texto,
                'activo' => true,
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ], ['Picante', 'Tibia', 'Fría', 'Término medio'])
        );
    }
}
