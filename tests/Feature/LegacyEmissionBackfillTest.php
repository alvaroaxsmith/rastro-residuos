<?php

declare(strict_types=1);

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * MTRs despachados antes dos fatores versionados recebem o fator legado
 * ilustrativo (0,1 kg CO2e/t·km, sem WTT), marcado como tal (ADR 0004).
 */
class LegacyEmissionBackfillTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = '2026_12_01_000002_add_emission_columns_to_manifests_table.php';

    #[Test]
    public function mtr_antigo_recebe_o_fator_legado_e_emissoes_congeladas(): void
    {
        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        $received = $this->issueManifest();
        $issued = $this->issueManifest();

        // Estado de antes da migração: recebido, mas sem fator nem emissões.
        DB::table('manifests')->where('id', $received)->update([
            'status' => 'recebido',
            'dispatched_at' => '2026-11-30 09:00:00',
            'vehicle_plate' => 'ABC1234',
            'received_at' => '2026-11-30 13:00:00',
            'received_weight_kg' => 1800,
        ]);

        $this->migration()->backfillLegacyFactor();

        // 1,8 t × 150 km × 0,1 = 27 kg CO2e, só escapamento
        $this->getJson("/api/manifests/{$received}")
            ->assertJsonPath('data.vehicle_type', null)
            ->assertJsonPath('data.transport_emissions.status', 'final')
            ->assertJsonPath('data.transport_emissions.kg_co2e', 27)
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
        $ids = [];
        foreach ([['G', '11222333000181', 'gerador'], ['T', '11444777000161', 'transportador'], ['R', '12345678000195', 'destinador']] as [$name, $cnpj, $role]) {
            $ids[$role] = DB::table('partners')->where('cnpj', $cnpj)->value('id')
                ?? $this->postJson('/api/partners', compact('name', 'cnpj', 'role'))->json('data.id');
        }

        return $this->postJson('/api/manifests', [
            'generator_id' => $ids['gerador'],
            'transporter_id' => $ids['transportador'],
            'receiver_id' => $ids['destinador'],
            'distance_km' => 150,
            'items' => [['ibama_code' => '15 01 01', 'description' => 'Papel', 'class' => 'IIA', 'quantity_kg' => 2000]],
        ])->json('data.id');
    }
}
