<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Emission\EmissionFactorRepository;
use App\Domain\Emission\VehicleType;
use App\Infrastructure\Persistence\Eloquent\Models\EmissionFactorModel;
use Database\Seeders\EmissionFactorSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class EmissionFactorRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private EmissionFactorRepository $factors;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(EmissionFactorSeeder::class);
        $this->factors = $this->app->make(EmissionFactorRepository::class);
    }

    #[Test]
    public function seed_carrega_os_fatores_defra_2025_para_os_seis_tipos_de_veiculo(): void
    {
        $factors = $this->factors->effectiveAt(new DateTimeImmutable('2026-12-01'));

        $this->assertCount(6, $factors);

        $carreta = $this->factors->effectiveFor(VehicleType::Carreta, new DateTimeImmutable('2026-12-01'));
        $this->assertNotNull($carreta);
        $this->assertSame('DEFRA', $carreta->source);
        $this->assertSame('2025', $carreta->sourceVersion);
        $this->assertSame(0.01799, $carreta->wttKgCo2ePerTkm);
        $this->assertSame(0.07703, $carreta->ttwKgCo2ePerTkm);
    }

    #[Test]
    public function seed_pode_rodar_mais_de_uma_vez_sem_duplicar_fatores(): void
    {
        $this->seed(EmissionFactorSeeder::class);

        $this->assertSame(6, EmissionFactorModel::query()->count());
    }

    #[Test]
    public function vale_o_fator_com_a_vigencia_mais_recente_ate_a_data(): void
    {
        $this->insertFactor(VehicleType::Carreta, ttw: 0.07500, validFrom: '2026-01-01', version: '2026');

        $this->assertSame('2025', $this->factors->effectiveFor(VehicleType::Carreta, new DateTimeImmutable('2025-12-31 23:59:59'))?->sourceVersion);
        $this->assertSame('2026', $this->factors->effectiveFor(VehicleType::Carreta, new DateTimeImmutable('2026-01-01 00:00:00'))?->sourceVersion);
        $this->assertSame('2025', $this->factors->effectiveFor(VehicleType::Toco, new DateTimeImmutable('2026-06-01'))?->sourceVersion);
    }

    #[Test]
    public function sem_fator_vigente_na_data_retorna_nulo(): void
    {
        $this->assertNull($this->factors->effectiveFor(VehicleType::Carreta, new DateTimeImmutable('2024-12-31')));
    }

    #[Test]
    public function fatores_nao_podem_ser_alterados_nem_apagados(): void
    {
        $model = EmissionFactorModel::query()->firstOrFail();

        try {
            $model->update(['ttw_kg_co2e_per_tkm' => 1]);
            $this->fail('update deveria ser bloqueado');
        } catch (LogicException) {
        }

        $this->expectException(LogicException::class);
        $model->delete();
    }

    private function insertFactor(VehicleType $type, float $ttw, string $validFrom, string $version): void
    {
        EmissionFactorModel::query()->create([
            'id' => fake()->uuid(),
            'vehicle_type' => $type->value,
            'fuel' => 'diesel',
            'wtt_kg_co2e_per_tkm' => 0.01,
            'ttw_kg_co2e_per_tkm' => $ttw,
            'source' => 'DEFRA',
            'source_version' => $version,
            'source_reference' => 'teste',
            'valid_from' => $validFrom,
        ]);
    }
}
