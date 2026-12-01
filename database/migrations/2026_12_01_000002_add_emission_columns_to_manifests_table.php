<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_FACTOR_ID = '01938000-0000-7000-8000-000000000000';

    public function up(): void
    {
        Schema::table('manifests', function (Blueprint $table): void {
            // Congelados no despacho (tipo e fator) e no recebimento (emissões).
            $table->string('vehicle_type', 20)->nullable()->after('vehicle_plate');
            $table->foreignUuid('emission_factor_id')->nullable()->after('vehicle_type')->constrained('emission_factors');
            $table->decimal('emissions_wtt_kg_co2e', 12, 3)->nullable()->after('received_weight_kg');
            $table->decimal('emissions_ttw_kg_co2e', 12, 3)->nullable()->after('emissions_wtt_kg_co2e');
        });

        $this->backfillLegacyFactor();
    }

    /**
     * MTRs despachados antes dos fatores versionados recebem o fator único e
     * ilustrativo que a API usava (ESG_TRANSPORT_FACTOR, padrão 0,1), sem a
     * parcela WTT. Os recebidos têm as emissões congeladas com ele.
     */
    public function backfillLegacyFactor(): void
    {
        $pending = DB::table('manifests')->whereNotNull('dispatched_at')->whereNull('emission_factor_id');

        if (! $pending->exists()) {
            return;
        }

        $ttwFactor = (float) env('ESG_TRANSPORT_FACTOR', 0.1);

        DB::table('emission_factors')->insertOrIgnore([
            'id' => self::LEGACY_FACTOR_ID,
            'vehicle_type' => null,
            'fuel' => 'diesel',
            'wtt_kg_co2e_per_tkm' => 0,
            'ttw_kg_co2e_per_tkm' => $ttwFactor,
            'source' => 'legado-ilustrativo',
            'source_version' => '0',
            'source_reference' => 'ESG_TRANSPORT_FACTOR: fator único ilustrativo, sem WTT',
            'valid_from' => '2000-01-01',
        ]);

        foreach ($pending->get(['id', 'status', 'distance_km', 'received_weight_kg']) as $manifest) {
            $values = ['emission_factor_id' => self::LEGACY_FACTOR_ID];

            if ($manifest->status === 'recebido' && $manifest->received_weight_kg !== null) {
                $tonneKm = ((float) $manifest->received_weight_kg / 1000) * (float) $manifest->distance_km;
                $values['emissions_wtt_kg_co2e'] = 0;
                $values['emissions_ttw_kg_co2e'] = round($tonneKm * $ttwFactor, 3);
            }

            DB::table('manifests')->where('id', $manifest->id)->update($values);
        }
    }

    public function down(): void
    {
        Schema::table('manifests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('emission_factor_id');
            $table->dropColumn(['vehicle_type', 'emissions_wtt_kg_co2e', 'emissions_ttw_kg_co2e']);
        });

        DB::table('emission_factors')->where('id', self::LEGACY_FACTOR_ID)->delete();
    }
};
