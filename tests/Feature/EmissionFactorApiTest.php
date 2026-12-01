<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Infrastructure\Persistence\Eloquent\Models\EmissionFactorModel;
use Carbon\CarbonImmutable;
use Database\Seeders\EmissionFactorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EmissionFactorApiTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/emission-factors';

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-11-30 08:00:00');
        $this->seed(EmissionFactorSeeder::class);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function lista_os_fatores_vigentes_hoje_um_por_tipo_de_veiculo(): void
    {
        $this->getJson(self::URL)
            ->assertOk()
            ->assertJsonPath('at', '2026-11-30')
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.*.vehicle_type', ['vuc', 'toco', 'truck', 'carreta', 'bitrem', 'rodotrem'])
            ->assertJsonPath('data.3', [
                'vehicle_type' => 'carreta',
                'fuel' => 'diesel',
                'source' => 'DEFRA',
                'source_version' => '2025',
                'source_reference' => 'HGV (all diesel) · Articulated (>33t) · Average laden',
                'wtt_kg_co2e_per_tkm' => 0.01799,
                'ttw_kg_co2e_per_tkm' => 0.07703,
                'valid_from' => '2025-01-01',
            ]);
    }

    #[Test]
    public function consulta_os_fatores_vigentes_em_outra_data(): void
    {
        EmissionFactorModel::query()->create([
            'id' => fake()->uuid(), 'vehicle_type' => 'carreta', 'fuel' => 'diesel',
            'wtt_kg_co2e_per_tkm' => 0.018, 'ttw_kg_co2e_per_tkm' => 0.075,
            'source' => 'DEFRA', 'source_version' => '2026', 'source_reference' => 'teste', 'valid_from' => '2026-01-01',
        ]);

        $this->getJson(self::URL)->assertJsonPath('data.3.source_version', '2026');
        $this->getJson(self::URL.'?at=2025-06-01')->assertJsonPath('data.3.source_version', '2025');
        $this->getJson(self::URL.'?at=2024-12-31')->assertJsonCount(0, 'data');
    }

    #[Test]
    public function data_de_consulta_invalida_retorna_422(): void
    {
        $this->getJson(self::URL.'?at=ontem')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['at' => 'O campo data de referência deve ser uma data válida.']);
    }
}
