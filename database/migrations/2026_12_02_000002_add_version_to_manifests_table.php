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
        Schema::table('manifests', function (Blueprint $table): void {
            $table->unsignedInteger('version')->default(0)->after('status');
        });

        $this->backfillVersions();
    }

    public function backfillVersions(): void
    {
        DB::table('manifests')->update([
            'version' => DB::raw('(SELECT COUNT(*) FROM manifest_events WHERE manifest_events.manifest_id = manifests.id)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('manifests', function (Blueprint $table): void {
            $table->dropColumn('version');
        });
    }
};
