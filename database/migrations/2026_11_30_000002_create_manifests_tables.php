<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manifests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('number', 20)->unique();
            $table->foreignUuid('generator_id')->constrained('partners');
            $table->foreignUuid('transporter_id')->constrained('partners');
            $table->foreignUuid('receiver_id')->constrained('partners');
            $table->string('status', 20)->index();
            $table->decimal('distance_km', 10, 2);
            $table->timestamp('issued_at');
            $table->timestamp('dispatched_at')->nullable();
            $table->string('vehicle_plate', 7)->nullable();
            $table->timestamp('received_at')->nullable()->index();
            $table->decimal('received_weight_kg', 12, 3)->nullable();
            $table->string('cancellation_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('manifest_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('manifest_id')->constrained('manifests')->cascadeOnDelete();
            $table->string('ibama_code', 10);
            $table->string('description');
            $table->string('waste_class', 3);
            $table->decimal('quantity_kg', 12, 3);
        });

        Schema::create('manifest_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('manifest_id')->constrained('manifests');
            $table->string('type', 50);
            $table->json('payload');
            $table->timestamp('occurred_at');
            $table->index(['manifest_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('manifest_events');
        Schema::dropIfExists('manifest_items');
        Schema::dropIfExists('manifests');
    }
};
