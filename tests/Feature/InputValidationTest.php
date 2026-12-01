<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Contrato de validação de formato: entrada malformada é rejeitada com 422
 * antes de chegar ao caso de uso.
 */
class InputValidationTest extends TestCase
{
    use RefreshDatabase;

    private const MTR_ID = '019388a0-0000-7000-8000-000000000000';

    #[Test]
    public function despacho_sem_placa_retorna_422(): void
    {
        $this->postJson('/api/manifests/'.self::MTR_ID.'/dispatch', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('vehicle_plate');
    }

    #[Test]
    public function despacho_com_placa_longa_demais_retorna_422(): void
    {
        $this->postJson('/api/manifests/'.self::MTR_ID.'/dispatch', ['vehicle_plate' => 'ABC-12345'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('vehicle_plate');
    }

    #[Test]
    public function recebimento_com_peso_zero_retorna_422(): void
    {
        $this->postJson('/api/manifests/'.self::MTR_ID.'/receive', ['received_weight_kg' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('received_weight_kg');
    }

    #[Test]
    public function recebimento_com_peso_nao_numerico_retorna_422(): void
    {
        $this->postJson('/api/manifests/'.self::MTR_ID.'/receive', ['received_weight_kg' => 'muito'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('received_weight_kg');
    }

    #[Test]
    public function cancelamento_sem_motivo_retorna_422(): void
    {
        $this->postJson('/api/manifests/'.self::MTR_ID.'/cancel', [])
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
        $this->getJson('/api/reports/emissions?from=2026-11-30&to=2026-11-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('to');
    }
}
