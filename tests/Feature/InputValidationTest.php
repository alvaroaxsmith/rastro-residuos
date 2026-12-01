<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Partner\PartnerRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\CreatesCompanies;
use Tests\TestCase;

class InputValidationTest extends TestCase
{
    use CreatesCompanies;
    use RefreshDatabase;

    private const MTR_ID = '019388a0-0000-7000-8000-000000000000';

    private const INVERTED_PERIOD_URL = '/api/reports/emissions?from=2026-11-30&to=2026-11-01';

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAsCompany($this->company('Indústria Exemplo', '11222333000181', PartnerRole::Generator));
    }

    #[Test]
    public function despacho_sem_placa_retorna_422(): void
    {
        $this->postJson($this->mtrUrl('dispatch'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('vehicle_plate');
    }

    #[Test]
    public function mensagens_de_validacao_saem_em_portugues_com_nome_do_campo(): void
    {
        $this->postJson($this->mtrUrl('dispatch'), [])
            ->assertJsonValidationErrors(['vehicle_plate' => 'O campo placa do veículo é obrigatório.']);

        $this->postJson($this->mtrUrl('receive'), ['received_weight_kg' => 0])
            ->assertJsonValidationErrors(['received_weight_kg' => 'O campo peso recebido (kg) deve ser maior que 0.']);

        $this->getJson(self::INVERTED_PERIOD_URL)
            ->assertJsonValidationErrors(['to' => 'O campo data final deve ser uma data igual ou posterior a data inicial.']);
    }

    #[Test]
    public function despacho_sem_tipo_de_veiculo_ou_com_tipo_desconhecido_retorna_422(): void
    {
        $this->postJson($this->mtrUrl('dispatch'), ['vehicle_plate' => 'ABC1234'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vehicle_type' => 'O campo tipo de veículo é obrigatório.']);

        $this->postJson($this->mtrUrl('dispatch'), ['vehicle_plate' => 'ABC1234', 'vehicle_type' => 'bicicleta'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('vehicle_type');
    }

    #[Test]
    public function despacho_com_placa_longa_demais_retorna_422(): void
    {
        $this->postJson($this->mtrUrl('dispatch'), ['vehicle_plate' => 'ABC-12345'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('vehicle_plate');
    }

    #[Test]
    public function recebimento_com_peso_zero_retorna_422(): void
    {
        $this->postJson($this->mtrUrl('receive'), ['received_weight_kg' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('received_weight_kg');
    }

    #[Test]
    public function recebimento_com_peso_nao_numerico_retorna_422(): void
    {
        $this->postJson($this->mtrUrl('receive'), ['received_weight_kg' => 'muito'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('received_weight_kg');
    }

    #[Test]
    public function cancelamento_sem_motivo_retorna_422(): void
    {
        $this->postJson($this->mtrUrl('cancel'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('reason');
    }

    #[Test]
    public function relatorio_sem_periodo_retorna_422(): void
    {
        $this->getJson('/api/reports/emissions')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['from', 'to']);
    }

    #[Test]
    public function relatorio_com_periodo_invertido_retorna_422(): void
    {
        $this->getJson(self::INVERTED_PERIOD_URL)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }

    private function mtrUrl(string $action): string
    {
        return '/api/manifests/'.self::MTR_ID.'/'.$action;
    }
}
