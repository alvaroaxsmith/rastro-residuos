<?php

declare(strict_types=1);

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ManifestFlowTest extends TestCase
{
    use RefreshDatabase;

    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        config(['esg.transport_factor_kgco2e_per_tkm' => 0.1]);

        $this->ids = [
            'generator_id' => $this->partner('Indústria Exemplo', '11222333000181', 'gerador'),
            'transporter_id' => $this->partner('Transporte Verde', '11444777000161', 'transportador'),
            'receiver_id' => $this->partner('Aterro Licenciado', '12345678000195', 'destinador'),
        ];
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function fluxo_completo_emissao_despacho_recebimento_e_auditoria(): void
    {
        $id = $this->postJson('/api/manifests', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.number', '2026-000001')
            ->assertJsonPath('data.status', 'emitido')
            ->assertJsonPath('data.total_weight_kg', 2000)
            ->json('data.id');

        CarbonImmutable::setTestNow('2026-11-30 09:00:00');
        $this->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'BRA2E19'])
            ->assertOk()
            ->assertJsonPath('data.status', 'em_transporte');

        CarbonImmutable::setTestNow('2026-11-30 13:00:00');
        $this->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 1800])
            ->assertOk()
            ->assertJsonPath('data.status', 'recebido')
            ->assertJsonPath('data.weight_divergence_pct', 10)
            // 1,8 t × 150 km × 0,1 = 27 kg CO2e
            ->assertJsonPath('data.transport_emissions_kg_co2e', 27);

        $this->getJson("/api/manifests/{$id}/history")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.type', 'manifesto.emitido')
            ->assertJsonPath('data.2.type', 'manifesto.recebido')
            ->assertJsonPath('data.2.payload.divergencia_acima_do_limite', true);
    }

    #[Test]
    public function transicao_invalida_retorna_409(): void
    {
        $id = $this->postJson('/api/manifests', $this->payload())->json('data.id');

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

        $this->postJson('/api/manifests', $payload)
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
            $id = $this->postJson('/api/manifests', $this->payload($weight))->json('data.id');
            $this->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'ABC1234']);
            $this->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => $weight]);
        }

        // MTR apenas emitido não entra no relatório.
        $this->postJson('/api/manifests', $this->payload(5000));

        $this->getJson('/api/reports/emissions?from=2026-11-01&to=2026-11-30')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.mtrs', 2)
            ->assertJsonPath('data.0.peso_kg', 3000)
            // (2 t + 1 t) × 150 km × 0,1 = 45 kg CO2e
            ->assertJsonPath('data.0.emissoes_kg_co2e', 45);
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

    private function partner(string $name, string $cnpj, string $role): string
    {
        return $this->postJson('/api/partners', compact('name', 'cnpj', 'role'))->json('data.id');
    }
}
