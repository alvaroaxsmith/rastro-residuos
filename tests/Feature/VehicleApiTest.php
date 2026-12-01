<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class VehicleApiTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private const URL = '/api/vehicles';

    private const CARRETA = ['vehicle_plate' => 'bra-2e19', 'vehicle_type' => 'carreta'];

    private Partner $transporter;

    private Partner $otherTransporter;

    private Partner $generator;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        $this->transporter = $this->company('Transporte Verde', '11444777000161', PartnerRole::Transporter);
        $this->otherTransporter = $this->company('Rodovia Limpa', '34028316000103', PartnerRole::Transporter);
        $this->generator = $this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function transportador_cadastra_veiculo_com_placa_normalizada_e_diesel_por_padrao(): void
    {
        $this->as($this->transporter)->postJson(self::URL, self::CARRETA)
            ->assertCreated()
            ->assertJsonPath('data.vehicle_plate', 'BRA2E19')
            ->assertJsonPath('data.vehicle_type', 'carreta')
            ->assertJsonPath('data.fuel', 'diesel')
            ->assertJsonPath('data.registered_at', '2026-11-30T08:00:00+00:00');
    }

    #[Test]
    public function transportador_lista_so_os_veiculos_ativos_da_propria_frota(): void
    {
        $this->as($this->transporter)->postJson(self::URL, self::CARRETA)->assertCreated();
        $removed = $this->as($this->transporter)->postJson(self::URL, ['vehicle_plate' => 'ABC1234', 'vehicle_type' => 'toco'])->json('data.id');
        $this->as($this->transporter)->deleteJson(self::URL."/{$removed}")->assertNoContent();
        $this->as($this->otherTransporter)->postJson(self::URL, ['vehicle_plate' => 'XYZ9876', 'vehicle_type' => 'truck'])->assertCreated();

        $this->as($this->transporter)->getJson(self::URL)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.vehicle_plate', 'BRA2E19');
    }

    #[Test]
    public function placa_ativa_em_qualquer_frota_nao_pode_ser_cadastrada_de_novo(): void
    {
        $this->as($this->transporter)->postJson(self::URL, self::CARRETA)->assertCreated();

        foreach ([$this->transporter, $this->otherTransporter] as $company) {
            $this->as($company)->postJson(self::URL, ['vehicle_plate' => 'BRA2E19', 'vehicle_type' => 'toco'])
                ->assertConflict()
                ->assertExactJson(['message' => 'A placa BRA2E19 já está ativa em uma frota.']);
        }
    }

    #[Test]
    public function desativar_libera_a_placa_para_outra_frota(): void
    {
        $id = $this->as($this->transporter)->postJson(self::URL, self::CARRETA)->json('data.id');

        $this->as($this->transporter)->deleteJson(self::URL."/{$id}")->assertNoContent();

        $this->as($this->otherTransporter)->postJson(self::URL, self::CARRETA)->assertCreated();
    }

    #[Test]
    public function veiculo_de_outra_frota_ou_ja_desativado_nao_e_encontrado(): void
    {
        $id = $this->as($this->transporter)->postJson(self::URL, self::CARRETA)->json('data.id');

        $this->as($this->otherTransporter)->deleteJson(self::URL."/{$id}")->assertNotFound();

        $this->as($this->transporter)->deleteJson(self::URL."/{$id}")->assertNoContent();
        $this->as($this->transporter)->deleteJson(self::URL."/{$id}")->assertNotFound();
    }

    #[Test]
    public function so_transportador_tem_frota(): void
    {
        $this->as($this->generator)->postJson(self::URL, self::CARRETA)
            ->assertForbidden()
            ->assertJsonPath('message', 'Só transportadores cadastram veículos.');

        $this->as($this->generator)->getJson(self::URL)
            ->assertForbidden()
            ->assertJsonPath('message', 'Só transportadores têm frota.');
    }

    #[Test]
    public function cadastro_valida_placa_tipo_e_combustivel(): void
    {
        $this->as($this->transporter)->postJson(self::URL, [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vehicle_plate', 'vehicle_type']);

        $this->as($this->transporter)->postJson(self::URL, [...self::CARRETA, 'fuel' => 'gasolina'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fuel']);

        $this->as($this->transporter)->postJson(self::URL, ['vehicle_plate' => 'AB12345', 'vehicle_type' => 'carreta'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'Placa de veículo inválida: AB12345.']);
    }

    #[Test]
    public function frota_exige_autenticacao(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
    }
}
