<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('manifest_events', function (Blueprint $table): void {
            $table->uuid('actor_partner_id')->nullable()->after('payload');
            $table->uuid('actor_user_id')->nullable()->after('actor_partner_id');
        });
    }

    public function down(): void
    {
        Schema::table('manifest_events', function (Blueprint $table): void {
            $table->dropColumn(['actor_partner_id', 'actor_user_id']);
        });
    }
};
