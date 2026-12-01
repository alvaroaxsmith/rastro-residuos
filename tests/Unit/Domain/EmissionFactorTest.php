<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Emission\EmissionFactor;
use App\Domain\Emission\Fuel;
use App\Domain\Emission\VehicleType;
use App\Domain\Shared\DomainRuleViolationException;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class EmissionFactorTest extends TestCase
{
    #[Test]
    public function calcula_producao_do_combustivel_e_escapamento_por_tonelada_km(): void
    {
        // 2 t × 150 km = 300 t·km
        $emissions = $this->carreta()->emissionsFor(weightKg: 2000, distanceKm: 150);

        $this->assertSame(5.397, $emissions->wttKgCo2e);   // 300 × 0,01799
        $this->assertSame(23.109, $emissions->ttwKgCo2e);  // 300 × 0,07703
        $this->assertSame(28.506, $emissions->totalKgCo2e());
    }

    #[Test]
    public function arredonda_as_emissoes_em_gramas(): void
    {
        // 1,234 t × 7 km = 8,638 t·km
        $emissions = $this->carreta()->emissionsFor(weightKg: 1234, distanceKm: 7);

        $this->assertSame(0.155, $emissions->wttKgCo2e);   // 0,15540
        $this->assertSame(0.665, $emissions->ttwKgCo2e);   // 0,66538
        $this->assertSame(0.82, $emissions->totalKgCo2e());
    }

    #[Test]
    public function fator_de_escapamento_precisa_ser_positivo(): void
    {
        $this->expectException(DomainRuleViolationException::class);

        $this->factor(wtt: 0.01, ttw: 0.0);
    }

    #[Test]
    public function fator_de_producao_do_combustivel_nao_pode_ser_negativo(): void
    {
        $this->expectException(DomainRuleViolationException::class);

        $this->factor(wtt: -0.01, ttw: 0.07);
    }

    #[Test]
    public function fator_legado_nao_tem_tipo_de_veiculo(): void
    {
        $legacy = new EmissionFactor(
            id: 'legado',
            vehicleType: null,
            fuel: Fuel::Diesel,
            wttKgCo2ePerTkm: 0.0,
            ttwKgCo2ePerTkm: 0.1,
            source: EmissionFactor::LEGACY_SOURCE,
            sourceVersion: '0',
            sourceReference: 'teste',
            validFrom: new DateTimeImmutable('2000-01-01'),
        );

        $this->assertTrue($legacy->isLegacy());
        $this->assertFalse($this->carreta()->isLegacy());
    }

    private function carreta(): EmissionFactor
    {
        return $this->factor(wtt: 0.01799, ttw: 0.07703);
    }

    private function factor(float $wtt, float $ttw): EmissionFactor
    {
        return new EmissionFactor(
            id: 'f1',
            vehicleType: VehicleType::Carreta,
            fuel: Fuel::Diesel,
            wttKgCo2ePerTkm: $wtt,
            ttwKgCo2ePerTkm: $ttw,
            source: 'DEFRA',
            sourceVersion: '2025',
            sourceReference: 'teste',
            validFrom: new DateTimeImmutable('2025-01-01'),
        );
    }
}
