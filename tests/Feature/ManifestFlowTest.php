<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Emission\VehicleType;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use App\Infrastructure\Persistence\Eloquent\Models\EmissionFactorModel;
use Carbon\CarbonImmutable;
use Database\Seeders\EmissionFactorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class ManifestFlowTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private const MANIFESTS_URL = '/api/manifests';

    private const REPORT_URL = '/api/reports/emissions?from=2026-11-01&to=2026-11-30';

    private const CARRETA = ['vehicle_plate' => 'ABC1234'];

    private Partner $generator;

    private Partner $transporter;

    private Partner $receiver;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        $this->seed(EmissionFactorSeeder::class);

        $this->generator = $this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator);
        $this->transporter = $this->company('Transporte Verde', '11444777000161', PartnerRole::Transporter);
        $this->receiver = $this->company('Aterro Licenciado', '12345678000195', PartnerRole::Receiver);
        $this->vehicleOf($this->transporter, 'ABC1234');
        $this->vehicleOf($this->transporter, 'BRA2E19');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function fluxo_completo_emissao_despacho_recebimento_e_auditoria(): void
    {
        $id = $this->as($this->generator)->postJson(self::MANIFESTS_URL, $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.number', '2026-000001')
            ->assertJsonPath('data.status', 'emitido')
            ->assertJsonPath('data.total_weight_kg', 2000)
            ->assertJsonPath('data.transport_emissions', null)
            ->json('data.id');

        CarbonImmutable::setTestNow('2026-11-30 09:00:00');
        $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'bra-2e19'])
            ->assertOk()
            ->assertJsonPath('data.status', 'em_transporte')
            ->assertJsonPath('data.vehicle_plate', 'BRA2E19')
            ->assertJsonPath('data.vehicle_type', 'carreta')
            ->assertJsonPath('data.vehicle_id', $this->fleetVehicleId('BRA2E19'))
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
        $this->as($this->receiver)->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 1800])
            ->assertOk()
            ->assertJsonPath('data.status', 'recebido')
            ->assertJsonPath('data.weight_divergence_pct', 10)
            ->assertJsonPath('data.transport_emissions.status', 'final')
            ->assertJsonPath('data.transport_emissions.wtt_kg_co2e', 4.857)
            ->assertJsonPath('data.transport_emissions.ttw_kg_co2e', 20.798)
            ->assertJsonPath('data.transport_emissions.kg_co2e', 25.655);

        $this->as($this->generator)->getJson("/api/manifests/{$id}/history")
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
    public function historico_mostra_a_empresa_e_o_usuario_que_fizeram_cada_acao(): void
    {
        $generatorUser = $this->actingAsCompany($this->generator);
        $id = $this->postJson(self::MANIFESTS_URL, $this->payload())->json('data.id');

        $transporterUser = $this->actingAsCompany($this->transporter);
        $this->postJson("/api/manifests/{$id}/dispatch", self::CARRETA)->assertOk();

        $this->getJson("/api/manifests/{$id}/history")
            ->assertJsonPath('data.0.actor', ['partner_id' => $this->generator->id, 'user_id' => $generatorUser->id])
            ->assertJsonPath('data.1.actor', ['partner_id' => $this->transporter->id, 'user_id' => $transporterUser->id]);
    }

    #[Test]
    public function eventos_anteriores_a_autenticacao_aparecem_sem_ator(): void
    {
        $id = $this->issue();
        DB::table('manifest_events')->insert([
            'manifest_id' => $id,
            'type' => 'manifesto.emitido',
            'payload' => '{}',
            'occurred_at' => '2026-11-29 08:00:00',
        ]);

        $this->getJson("/api/manifests/{$id}/history")->assertJsonPath('data.0.actor', null);
    }

    #[Test]
    public function despacho_sem_fator_vigente_na_data_retorna_422(): void
    {
        CarbonImmutable::setTestNow('2024-06-01 08:00:00');
        $id = $this->issue();

        $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", self::CARRETA)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Não há fator de emissão vigente para o tipo de veículo carreta em 2024-06-01.');

        $this->getJson("/api/manifests/{$id}")->assertJsonPath('data.status', 'emitido');
    }

    #[Test]
    public function transicao_invalida_retorna_409(): void
    {
        $id = $this->issue();

        $this->as($this->receiver)->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => 100])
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

        $this->as($this->generator)->postJson(self::MANIFESTS_URL, $payload)
            ->assertStatus(422)
            ->assertJsonPath('message', fn (string $m) => str_contains($m, 'licença para resíduos perigosos'));
    }

    #[Test]
    public function mtr_inexistente_retorna_404(): void
    {
        $this->as($this->generator)->getJson('/api/manifests/019388a0-0000-7000-8000-000000000000')->assertNotFound();
    }

    #[Test]
    public function relatorio_soma_emissoes_por_gerador_no_periodo(): void
    {
        $this->deliver(2000);
        $this->deliver(1000);
        $this->issue(5000);

        $this->as($this->generator)->getJson(self::REPORT_URL)
            ->assertOk()
            ->assertJsonMissingPath('factor_kgco2e_per_tkm')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.generator', 'Indústria Exemplo')
            ->assertJsonPath('data.0.manifests', 2)
            ->assertJsonPath('data.0.weight_kg', 3000)
            ->assertJsonPath('data.0.wtt_kg_co2e', 8.096)
            ->assertJsonPath('data.0.ttw_kg_co2e', 34.664)
            ->assertJsonPath('data.0.kg_co2e', 42.76);
    }

    #[Test]
    public function relatorio_usa_o_valor_congelado_mesmo_se_surgir_fator_novo(): void
    {
        $id = $this->deliver(2000);

        EmissionFactorModel::query()->create([
            'id' => fake()->uuid(), 'vehicle_type' => 'carreta', 'fuel' => 'diesel',
            'wtt_kg_co2e_per_tkm' => 1, 'ttw_kg_co2e_per_tkm' => 1,
            'source' => 'DEFRA', 'source_version' => '2026', 'source_reference' => 'teste', 'valid_from' => '2026-01-01',
        ]);

        $this->as($this->generator)->getJson(self::REPORT_URL)->assertJsonPath('data.0.kg_co2e', 28.506);
        $this->getJson("/api/manifests/{$id}")->assertJsonPath('data.transport_emissions.kg_co2e', 28.506);
    }

    private function issue(float $weightKg = 2000): string
    {
        return $this->as($this->generator)->postJson(self::MANIFESTS_URL, $this->payload($weightKg))->json('data.id');
    }

    private function deliver(float $weightKg): string
    {
        $id = $this->issue($weightKg);
        $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", self::CARRETA)->assertOk();
        $this->as($this->receiver)->postJson("/api/manifests/{$id}/receive", ['received_weight_kg' => $weightKg])->assertOk();

        return $id;
    }

    /** @return array<string, mixed> */
    #[Test]
    public function mtr_informa_as_acoes_disponiveis_para_a_empresa_que_consulta(): void
    {
        $id = $this->as($this->generator)->postJson(self::MANIFESTS_URL, $this->payload())
            ->assertJsonPath('data.available_actions', ['cancel'])
            ->json('data.id');

        $this->as($this->transporter)->getJson("/api/manifests/{$id}")->assertJsonPath('data.available_actions', ['dispatch']);
        $this->as($this->receiver)->getJson("/api/manifests/{$id}")->assertJsonPath('data.available_actions', []);

        $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", self::CARRETA)
            ->assertJsonPath('data.available_actions', []);
        $this->as($this->receiver)->getJson("/api/manifests/{$id}")->assertJsonPath('data.available_actions', ['receive']);
        $this->as($this->generator)->getJson("/api/manifests/{$id}")->assertJsonPath('data.available_actions', []);
    }

    #[Test]
    public function despacho_so_aceita_veiculo_ativo_da_frota_do_transportador_do_mtr(): void
    {
        $other = $this->company('Rodovia Limpa', '34028316000103', PartnerRole::Transporter);
        $this->vehicleOf($other, 'XYZ9876');
        $id = $this->issue();

        foreach (['XYZ9876', 'DEF5678'] as $plate) {
            $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => $plate])
                ->assertUnprocessable()
                ->assertExactJson(['message' => "A placa {$plate} não está na frota ativa do transportador do MTR."]);
        }

        $this->as($this->transporter)->deleteJson('/api/vehicles/'.$this->fleetVehicleId('ABC1234'))->assertNoContent();
        $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", self::CARRETA)
            ->assertUnprocessable()
            ->assertJsonPath('message', 'A placa ABC1234 não está na frota ativa do transportador do MTR.');

        $this->getJson("/api/manifests/{$id}")->assertJsonPath('data.status', 'emitido');
    }

    #[Test]
    public function papel_e_verificado_antes_da_placa_e_do_fator(): void
    {
        $id = $this->issue();

        $this->as($this->generator)->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'DEF5678'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Só o transportador do MTR pode despachá-lo.');
    }

    #[Test]
    public function tipo_do_veiculo_cadastrado_define_o_fator_do_despacho(): void
    {
        $this->vehicleOf($this->transporter, 'TOC0001', VehicleType::Toco);
        $id = $this->issue();

        $this->as($this->transporter)->postJson("/api/manifests/{$id}/dispatch", ['vehicle_plate' => 'TOC0001', 'vehicle_type' => 'carreta'])
            ->assertOk()
            ->assertJsonPath('data.vehicle_type', 'toco')
            ->assertJsonPath('data.transport_emissions.factor.vehicle_type', 'toco');
    }

    private function fleetVehicleId(string $plate): string
    {
        return (string) DB::table('vehicles')->where('plate', $plate)->value('id');
    }

    private function payload(float $weightKg = 2000): array
    {
        return [
            'transporter_id' => $this->transporter->id,
            'receiver_id' => $this->receiver->id,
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
