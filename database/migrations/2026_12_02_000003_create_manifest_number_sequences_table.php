<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manifest_number_sequences', function (Blueprint $table): void {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number');
        });

        $this->backfillFromExistingManifests();
    }

    public function backfillFromExistingManifests(): void
    {
        $lastByYear = [];

        foreach (DB::table('manifests')->pluck('number') as $number) {
            [$year, $sequence] = array_map(intval(...), explode('-', (string) $number, 2));
            $lastByYear[$year] = max($lastByYear[$year] ?? 0, $sequence);
        }

        foreach ($lastByYear as $year => $lastNumber) {
            DB::table('manifest_number_sequences')->insert(['year' => $year, 'last_number' => $lastNumber]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manifest_number_sequences');
    }
};
