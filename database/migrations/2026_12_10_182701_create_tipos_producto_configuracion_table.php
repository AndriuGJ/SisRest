<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tipos_producto_configuracion', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 30)->unique();
            $table->string('nombre', 60);
            $table->string('descripcion', 255);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        $ahora = now();
        DB::table('tipos_producto_configuracion')->insert([
            ['codigo' => 'plato', 'nombre' => 'Plato', 'descripcion' => 'Producto de preparación diaria.', 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['codigo' => 'bebida', 'nombre' => 'Bebida', 'descripcion' => 'Bebida preparada o servida.', 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['codigo' => 'reventa', 'nombre' => 'Reventa', 'descripcion' => 'Producto comprado listo para vender.', 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['codigo' => 'combo', 'nombre' => 'Combo', 'descripcion' => 'Agrupa productos y utiliza sus existencias.', 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['codigo' => 'adicional', 'nombre' => 'Adicional', 'descripcion' => 'Producto adicional de preparación diaria.', 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
            ['codigo' => 'menu', 'nombre' => 'Menú fijo', 'descripcion' => 'Menú de preparación diaria.', 'activo' => true, 'created_at' => $ahora, 'updated_at' => $ahora],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tipos_producto_configuracion');
    }
};
