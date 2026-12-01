<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Somente inserção: uma revisão da fonte entra como novas linhas com
        // outro valid_from. Vale o maior valid_from até a data (ADR 0004).
        Schema::create('emission_factors', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('vehicle_type', 20)->nullable(); // nulo só no fator legado
            $table->string('fuel', 20);
            $table->decimal('wtt_kg_co2e_per_tkm', 10, 5);
            $table->decimal('ttw_kg_co2e_per_tkm', 10, 5);
            $table->string('source', 50);
            $table->string('source_version', 20);
            $table->string('source_reference');
            $table->date('valid_from');
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['source', 'source_version', 'vehicle_type', 'fuel']);
            $table->index(['vehicle_type', 'fuel', 'valid_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('emission_factors');
    }
};
