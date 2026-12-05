<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resumenes_diarios', function (Blueprint $table): void {
            $table->string('proveedor', 20)->nullable();
            $table->text('xml_url')->nullable();
            $table->text('cdr_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('resumenes_diarios', function (Blueprint $table): void {
            $table->dropColumn(['proveedor', 'xml_url', 'cdr_url']);
        });
    }
};
