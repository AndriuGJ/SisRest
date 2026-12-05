<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('comprobantes', function (Blueprint $table) {
            $table->timestamp('envio_encolado_at')->nullable();
            $table->string('envio_cola_error', 255)->nullable();
        });
        // No backfill: historical pending or uncertain documents are never automatically queued.
    }

    public function down(): void
    {
        Schema::table('comprobantes', fn (Blueprint $table) => $table->dropColumn(['envio_encolado_at', 'envio_cola_error']));
    }
};
