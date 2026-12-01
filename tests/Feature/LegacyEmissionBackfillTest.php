<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\PartnerRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class LegacyEmissionBackfillTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private const MIGRATION = '2026_12_01_000002_add_emission_columns_to_manifests_table.php';

    private const LEGACY_TTW_FOR_1_8_T_OVER_150_KM = 27;

    #[Test]
    public function mtr_antigo_recebe_o_fator_legado_e_emissoes_congeladas(): void
    {
        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        $received = $this->issueManifest();
        $issued = $this->issueManifest();

        DB::table('manifests')->where('id', $received)->update([
            'status' => 'recebido',
            'dispatched_at' => '2026-11-30 09:00:00',
            'vehicle_plate' => 'ABC1234',
            'received_at' => '2026-11-30 13:00:00',
            'received_weight_kg' => 1800,
        ]);

        $this->migration()->backfillLegacyFactor();

        $this->getJson("/api/manifests/{$received}")
            ->assertJsonPath('data.vehicle_type', null)
            ->assertJsonPath('data.transport_emissions.status', 'final')
            ->assertJsonPath('data.transport_emissions.kg_co2e', self::LEGACY_TTW_FOR_1_8_T_OVER_150_KM)
            ->assertJsonPath('data.transport_emissions.wtt_kg_co2e', 0)
            ->assertJsonPath('data.transport_emissions.factor.source', 'legado-ilustrativo');

        $this->getJson("/api/manifests/{$issued}")
            ->assertJsonPath('data.transport_emissions', null);

        CarbonImmutable::setTestNow();
    }

    #[Test]
    public function sem_mtr_despachado_nao_cria_o_fator_legado(): void
    {
        $this->migration()->backfillLegacyFactor();

        $this->assertSame(0, DB::table('emission_factors')->where('source', 'legado-ilustrativo')->count());
    }

    private function migration(): object
    {
        return require database_path('migrations/'.self::MIGRATION);
    }

    private function issueManifest(): string
    {
        $generator = $this->company('G', '11222333000181', PartnerRole::Generator);
        $this->actingAsCompany($generator);

        return $this->postJson('/api/manifests', [
            'generator_id' => $generator->id,
            'transporter_id' => $this->company('T', '11444777000161', PartnerRole::Transporter)->id,
            'receiver_id' => $this->company('R', '12345678000195', PartnerRole::Receiver)->id,
            'distance_km' => 150,
            'items' => [['ibama_code' => '15 01 01', 'description' => 'Papel', 'class' => 'IIA', 'quantity_kg' => 2000]],
        ])->json('data.id');
    }
}
