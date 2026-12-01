<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Emission\Fuel;
use App\Domain\Emission\VehicleType;
use App\Domain\Partner\Cnpj;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\ActionNotAllowedException;
use App\Domain\Shared\Actor;
use App\Domain\Shared\DomainRuleViolationException;
use App\Domain\Vehicle\Vehicle;
use App\Domain\Vehicle\VehiclePlate;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class VehicleTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function placasValidas(): array
    {
        return [
            'padrão antigo' => ['ABC1234', 'ABC1234'],
            'padrão antigo com hífen' => ['abc-1234', 'ABC1234'],
            'Mercosul' => ['BRA2E19', 'BRA2E19'],
            'Mercosul com espaço e minúsculas' => [' bra 2e19 ', 'BRA2E19'],
        ];
    }

    #[Test]
    #[DataProvider('placasValidas')]
    public function placa_e_normalizada(string $informada, string $normalizada): void
    {
        $this->assertSame($normalizada, VehiclePlate::fromString($informada)->value);
    }

    #[Test]
    public function placa_fora_dos_padroes_e_recusada(): void
    {
        $this->expectException(DomainRuleViolationException::class);
        $this->expectExceptionMessage('Placa de veículo inválida: AB12345.');

        VehiclePlate::fromString('AB12345');
    }

    #[Test]
    public function transportador_cadastra_veiculo_ativo_na_propria_frota(): void
    {
        $vehicle = $this->register();

        $this->assertSame('transportador-id', $vehicle->transporterId);
        $this->assertSame('BRA2E19', $vehicle->plate->value);
        $this->assertSame(VehicleType::Carreta, $vehicle->type);
        $this->assertSame(Fuel::Diesel, $vehicle->fuel);
        $this->assertTrue($vehicle->isActive());
    }

    #[Test]
    public function so_transportador_cadastra_veiculo(): void
    {
        $this->expectException(ActionNotAllowedException::class);
        $this->expectExceptionMessage('Só transportadores cadastram veículos.');

        $this->register($this->partner(PartnerRole::Generator));
    }

    #[Test]
    public function papel_e_verificado_antes_da_placa(): void
    {
        $this->expectException(ActionNotAllowedException::class);

        Vehicle::register('v-1', $this->partner(PartnerRole::Generator), 'placa?', VehicleType::Carreta, Fuel::Diesel, new DateTimeImmutable);
    }

    #[Test]
    public function desativacao_tira_o_veiculo_da_frota(): void
    {
        $vehicle = $this->register();

        $vehicle->deactivate(new Actor('transportador-id', 'u-transportador'), new DateTimeImmutable('2026-12-01 10:00'));

        $this->assertFalse($vehicle->isActive());
        $this->assertEquals(new DateTimeImmutable('2026-12-01 10:00'), $vehicle->deactivatedAt());
    }

    #[Test]
    public function so_o_dono_desativa_o_veiculo(): void
    {
        $vehicle = $this->register();

        $this->expectException(ActionNotAllowedException::class);
        $vehicle->deactivate(new Actor('outro-transportador-id', 'u-outro'), new DateTimeImmutable('2026-12-01 10:00'));
    }

    private function register(?Partner $owner = null): Vehicle
    {
        return Vehicle::register(
            'v-1',
            $owner ?? $this->partner(PartnerRole::Transporter),
            'bra-2e19',
            VehicleType::Carreta,
            Fuel::Diesel,
            new DateTimeImmutable('2026-11-30 08:00'),
        );
    }

    private function partner(PartnerRole $role): Partner
    {
        return new Partner(
            id: $role->value.'-id',
            name: ucfirst($role->value).' S.A.',
            cnpj: Cnpj::fromString('11.222.333/0001-81'),
            role: $role,
            hazardousLicense: false,
        );
    }
}
