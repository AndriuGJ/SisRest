<?php

use Database\Seeders\NotaPredeterminadaSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notas_predeterminadas', function (Blueprint $table) {
            $table->id();
            $table->string('texto', 100)->unique();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        (new NotaPredeterminadaSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('notas_predeterminadas');
    }
};
