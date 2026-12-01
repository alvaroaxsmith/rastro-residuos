<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('transporter_id')->constrained('partners');
            $table->string('plate', 7);
            $table->string('active_plate', 7)->nullable()->unique();
            $table->string('vehicle_type', 20);
            $table->string('fuel', 20);
            $table->timestamp('registered_at');
            $table->timestamp('deactivated_at')->nullable();
            $table->index(['transporter_id', 'deactivated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
