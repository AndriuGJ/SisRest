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
        Schema::table('productos', function (Blueprint $table) {
            $table->foreignId('tipo_producto_configuracion_id')->nullable()->after('tipo')->constrained('tipos_producto_configuracion')->restrictOnDelete();
        });

        foreach (['plato', 'bebida', 'reventa', 'combo', 'adicional', 'menu'] as $tipo) {
            $tipoId = DB::table('tipos_producto_configuracion')->where('codigo', $tipo)->value('id');
            DB::table('productos')->where('tipo', $tipo)->update(['tipo_producto_configuracion_id' => $tipoId]);
        }
        Schema::table('productos', function (Blueprint $table) {
            //
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tipo_producto_configuracion_id');
        });
        Schema::table('productos', function (Blueprint $table) {
            //
        });
    }
};
