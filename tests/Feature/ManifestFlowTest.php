<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\PartnerRole;
use App\Infrastructure\Persistence\Eloquent\Models\EmissionFactorModel;
use Carbon\CarbonImmutable;
use Database\Seeders\EmissionFactorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class ManifestFlowTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private const MANIFESTS_URL = '/api/manifests';

    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        $this->seed(EmissionFactorSeeder::class);

        $generator = $this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator);
        $this->ids = [
            'generator_id' => $generator->id,
            'transporter_id' => $this->company('Transporte Verde', '11444777000161', PartnerRole::Transporter)->id,
            'receiver_id' => $this->company('Aterro Licenciado', '12345678000195', PartnerRole::Receiver)->id,
        ];
        $this->actingAsCompany($generator);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function fluxo_completo_emissao_despacho_recebimento_e_auditoria(): void
    {
        $id = $this->postJson(self::MANIFESTS_URL, $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.number', '2026-000001')
            ->assertJsonPath('data.status', 'emitido')
            ->assertJsonPath('data.total_weight_kg', 2000)
            ->assertJsonPath('data.transport_emissions', null)
            ->json('data.id');

        CarbonImmutable::setTestNow('2026-11-30 09:00:00');
        $this->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'BRA2E19', 'vehicle_type' => 'carreta'])
            ->assertOk()
            ->assertJsonPath('data.status', 'em_transporte')
            ->assertJsonPath('data.vehicle_type', 'carreta')
            // Estimativa com o peso declarado: 2 t × 150 km = 300 t·km
            ->assertJsonPath('data.transport_emissions.status', 'estimada')
            ->assertJsonPath('data.transport_emissions.wtt_kg_co2e', 5.397)
            ->assertJsonPath('data.transport_emissions.ttw_kg_co2e', 23.109)
            ->assertJsonPath('data.transport_emissions.kg_co2e', 28.506)
            ->assertJsonPath('data.transport_emissions.factor', [
                'vehicle_type' => 'carreta',
                'fuel' => 'diesel',
                'source' => 'DEFRA',
                'source_version' => '2025',
                'source_reference' => 'HGV (all diesel) · Articulated (>33t) · Average laden',
                'wtt_kg_co2e_per_tkm' => 0.01799,
                'ttw_kg_co2e_per_tkm' => 0.07703,
                'valid_from' => '2025-01-01',
            ]);

        CarbonImmutable::setTestNow('2026-11-30 13:00:00');
        $this->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 1800])
            ->assertOk()
            ->assertJsonPath('data.status', 'recebido')
            ->assertJsonPath('data.weight_divergence_pct', 10)
            // Valor final com o peso recebido: 1,8 t × 150 km = 270 t·km
            ->assertJsonPath('data.transport_emissions.status', 'final')
            ->assertJsonPath('data.transport_emissions.wtt_kg_co2e', 4.857)
            ->assertJsonPath('data.transport_emissions.ttw_kg_co2e', 20.798)
            ->assertJsonPath('data.transport_emissions.kg_co2e', 25.655);

        $this->getJson("/api/manifests/{$id}/history")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.type', 'manifesto.emitido')
            ->assertJsonPath('data.1.payload.tipo_veiculo', 'carreta')
            ->assertJsonPath('data.1.payload.fator.fonte', 'DEFRA')
            ->assertJsonPath('data.2.type', 'manifesto.recebido')
            ->assertJsonPath('data.2.payload.divergencia_acima_do_limite', true)
            ->assertJsonPath('data.2.payload.emissoes.total_kg_co2e', 25.655);
    }

    #[Test]
    public function despacho_sem_fator_vigente_na_data_retorna_422(): void
    {
        // Os fatores DEFRA 2025 valem a partir de 2025-01-01.
        CarbonImmutable::setTestNow('2024-06-01 08:00:00');
        $id = $this->postJson(self::MANIFESTS_URL, $this->payload())->json('data.id');

        $this->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'BRA2E19', 'vehicle_type' => 'carreta'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Não há fator de emissão vigente para o tipo de veículo carreta em 2024-06-01.');

        $this->getJson("/api/manifests/{$id}")->assertJsonPath('data.status', 'emitido');
    }

    #[Test]
    public function transicao_invalida_retorna_409(): void
    {
        $id = $this->postJson(self::MANIFESTS_URL, $this->payload())->json('data.id');

        $this->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 100])
            ->assertStatus(409);
    }

    #[Test]
    public function residuo_perigoso_sem_licenca_retorna_422(): void
    {
        $payload = $this->payload();
        $payload['items'][] = [
            'ibama_code' => '13 02 05*',
            'description' => 'Óleo lubrificante usado',
            'class' => 'I',
            'quantity_kg' => 50,
        ];

        $this->postJson(self::MANIFESTS_URL, $payload)
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'licença para resíduos perigosos'));
    }

    #[Test]
    public function mtr_inexistente_retorna_404(): void
    {
        $this->getJson('/api/manifests/019388a0-0000-7000-8000-000000000000')->assertNotFound();
    }

    #[Test]
    public function relatorio_soma_emissoes_por_gerador_no_periodo(): void
    {
        foreach ([2000, 1000] as $weight) {
            $id = $this->postJson(self::MANIFESTS_URL, $this->payload($weight))->json('data.id');
            $this->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'ABC1234', 'vehicle_type' => 'carreta']);
            $this->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => $weight]);
        }

        // MTR apenas emitido não entra no relatório.
        $this->postJson(self::MANIFESTS_URL, $this->payload(5000));

        $this->getJson('/api/reports/emissions?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonMissingPath('factor_kgco2e_per_tkm')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.generator', 'Indústria Exemplo')
            ->assertJsonPath('data.0.manifests', 2)
            ->assertJsonPath('data.0.weight_kg', 3000)
            // Soma dos valores congelados (carreta): 300 t·km + 150 t·km
            ->assertJsonPath('data.0.wtt_kg_co2e', 8.096)   // 5,397 + 2,699
            ->assertJsonPath('data.0.ttw_kg_co2e', 34.664)  // 23,109 + 11,555
            ->assertJsonPath('data.0.kg_co2e', 42.76);
    }

    #[Test]
    public function relatorio_usa_o_valor_congelado_mesmo_se_surgir_fator_novo(): void
    {
        $id = $this->postJson(self::MANIFESTS_URL, $this->payload(2000))->json('data.id');
        $this->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'ABC1234', 'vehicle_type' => 'carreta']);
        $this->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 2000]);

        // Uma revisão da fonte com vigência retroativa não muda o MTR já recebido.
        EmissionFactorModel::query()->create([
            'id' => fake()->uuid(), 'vehicle_type' => 'carreta', 'fuel' => 'diesel',
            'wtt_kg_co2e_per_tkm' => 1, 'ttw_kg_co2e_per_tkm' => 1,
            'source' => 'DEFRA', 'source_version' => '2026', 'source_reference' => 'teste', 'valid_from' => '2026-01-01',
        ]);

        $this->getJson('/api/reports/emissions?from=2026-11-01&to=2026-11-30')
            ->assertJsonPath('data.0.kg_co2e', 28.506);
        $this->getJson("/api/manifests/{$id}")
            ->assertJsonPath('data.transport_emissions.kg_co2e', 28.506);
    }

    private function payload(float $weightKg = 2000): array
    {
        return [
            ...$this->ids,
            'distance_km' => 150,
            'items' => [[
                'ibama_code' => '15 01 01',
                'description' => 'Embalagens de papel e cartão',
                'class' => 'IIA',
                'quantity_kg' => $weightKg,
            ]],
        ];
    }
}
