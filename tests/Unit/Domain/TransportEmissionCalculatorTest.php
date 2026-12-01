<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestStatus;
use App\Domain\Manifest\TransportEmissionCalculator;
use App\Domain\Manifest\WasteClass;
use App\Domain\Manifest\WasteItem;
use App\Domain\Shared\DomainRuleViolationException;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class TransportEmissionCalculatorTest extends TestCase
{
    #[Test]
    public function calcula_toneladas_vezes_km_vezes_fator(): void
    {
        // 2 t × 150 km × 0,1 kg CO2e/t·km = 30 kg CO2e
        $calculator = new TransportEmissionCalculator(0.1);

        $this->assertSame(30.0, $calculator->forManifest($this->manifest(declaredKg: 2000, receivedKg: null)));
    }

    #[Test]
    public function usa_o_peso_recebido_quando_existe(): void
    {
        $calculator = new TransportEmissionCalculator(0.1);

        // 1,8 t × 150 km × 0,1 = 27 kg CO2e
        $this->assertSame(27.0, $calculator->forManifest($this->manifest(declaredKg: 2000, receivedKg: 1800)));
    }

    #[Test]
    public function fator_precisa_ser_positivo(): void
    {
        $this->expectException(DomainRuleViolationException::class);

        new TransportEmissionCalculator(0);
    }

    private function manifest(float $declaredKg, ?float $receivedKg): Manifest
    {
        $at = new DateTimeImmutable('2026-11-30');

        return Manifest::reconstitute(
            'id', '2026-000001', 'g', 't', 'r',
            [new WasteItem('15 01 01', 'Papel', WasteClass::NonInertNonHazardous, $declaredKg)],
            150.0,
            $at,
            $receivedKg ? ManifestStatus::Received : ManifestStatus::Issued,
            null, null,
            $receivedKg ? $at : null,
            $receivedKg,
            null,
        );
    }
}
