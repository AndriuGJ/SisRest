<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tipos_producto_configuracion', function (Blueprint $table) {
            $table->string('tipo_operativo', 30)->default('plato')->after('codigo');
        });

        foreach (['plato', 'bebida', 'reventa', 'combo', 'adicional', 'menu'] as $tipo) {
            DB::table('tipos_producto_configuracion')->where('codigo', $tipo)->update(['tipo_operativo' => $tipo]);
        }
        Schema::table('tipos_producto_configuracion', function (Blueprint $table) {
            //
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('tipos_producto_configuracion', function (Blueprint $table) {
            $table->dropColumn('tipo_operativo');
        });
        Schema::table('tipos_producto_configuracion', function (Blueprint $table) {
            //
        });
    }
};
