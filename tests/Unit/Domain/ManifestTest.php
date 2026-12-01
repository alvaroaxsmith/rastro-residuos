<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Emission\EmissionFactor;
use App\Domain\Emission\Fuel;
use App\Domain\Emission\TransportEmissions;
use App\Domain\Emission\VehicleType;
use App\Domain\Manifest\Dispatch;
use App\Domain\Manifest\InconsistentManifestStateException;
use App\Domain\Manifest\InvalidTransitionException;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestEvent;
use App\Domain\Manifest\ManifestStatus;
use App\Domain\Manifest\ManifestTransition;
use App\Domain\Manifest\Receipt;
use App\Domain\Manifest\WasteClass;
use App\Domain\Manifest\WasteItem;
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

class ManifestTest extends TestCase
{
    private DateTimeImmutable $t0;

    protected function setUp(): void
    {
        $this->t0 = new DateTimeImmutable('2026-11-30 08:00:00');
    }

    #[Test]
    public function emite_mtr_e_registra_evento_de_emissao(): void
    {
        $mtr = $this->issue();

        $this->assertSame(ManifestStatus::Issued, $mtr->status());
        $this->assertSame(1200.0, $mtr->totalWeightKg());

        $events = $mtr->releaseEvents();
        $this->assertCount(1, $events);
        $this->assertSame(ManifestEvent::ISSUED, $events[0]->type);
        $this->assertSame([], $mtr->releaseEvents(), 'eventos liberados não devem se repetir');
    }

    #[Test]
    public function percorre_o_fluxo_completo_ate_o_recebimento(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'abc-1d23');
        $mtr->receive($this->receiverActor(), $this->t0->modify('+5 hours'), 1180.0);

        $this->assertSame(ManifestStatus::Received, $mtr->status());
        $this->assertSame('ABC1D23', $mtr->vehiclePlate());
        $this->assertEqualsWithDelta(0.0167, $mtr->weightDivergence(), 0.0001);

        $types = array_map(fn ($e) => $e->type, $mtr->releaseEvents());
        $this->assertSame([ManifestEvent::ISSUED, ManifestEvent::DISPATCHED, ManifestEvent::RECEIVED], $types);
    }

    #[Test]
    public function sinaliza_divergencia_de_peso_acima_da_tolerancia(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');
        $mtr->releaseEvents();

        $mtr->receive($this->receiverActor(), $this->t0->modify('+2 hours'), 1000.0, tolerance: 0.05);

        $received = $mtr->releaseEvents()[0];
        $this->assertTrue($received->payload['divergencia_acima_do_limite']);
        $this->assertSame(16.67, $received->payload['divergencia_percentual']);
    }

    #[Test]
    public function nao_recebe_mtr_que_nao_foi_despachado(): void
    {
        $mtr = $this->issue();

        $this->expectException(InvalidTransitionException::class);
        $mtr->receive($this->receiverActor(), $this->t0->modify('+1 hour'), 1200.0);
    }

    #[Test]
    public function nao_cancela_mtr_em_transporte(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');

        $this->expectException(InvalidTransitionException::class);
        $mtr->cancel($this->generatorActor(), $this->t0->modify('+2 hours'), 'Cliente desistiu da coleta');
    }

    #[Test]
    public function data_invalida_nao_altera_o_status(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+2 hours'), 'ABC1234');

        try {
            $mtr->receive($this->receiverActor(), $this->t0->modify('+1 hour'), 1200.0);
            $this->fail('Deveria rejeitar recebimento anterior ao despacho');
        } catch (DomainRuleViolationException) {
            $this->assertSame(ManifestStatus::InTransit, $mtr->status());
        }
    }

    #[Test]
    public function residuo_perigoso_exige_transportador_e_destinador_licenciados(): void
    {
        $this->expectException(DomainRuleViolationException::class);
        $this->expectExceptionMessageMatches('/licença para resíduos perigosos/');

        Manifest::issue(
            $this->generatorActor(),
            'id-1', '2026-000001',
            $this->partner(PartnerRole::Generator),
            $this->partner(PartnerRole::Transporter, licensed: false),
            $this->partner(PartnerRole::Receiver, licensed: true),
            [new WasteItem('16 06 01*', 'Baterias de chumbo', WasteClass::Hazardous, 300)],
            50,
            $this->t0,
        );
    }

    #[Test]
    public function rejeita_empresa_no_papel_errado(): void
    {
        $this->expectException(DomainRuleViolationException::class);

        Manifest::issue(
            $this->generatorActor(),
            'id-1', '2026-000001',
            $this->partner(PartnerRole::Transporter),
            $this->partner(PartnerRole::Transporter),
            $this->partner(PartnerRole::Receiver),
            [$this->paper()],
            50,
            $this->t0,
        );
    }

    #[Test]
    public function codigo_com_asterisco_precisa_ser_classe_i(): void
    {
        $this->expectException(DomainRuleViolationException::class);

        new WasteItem('16 06 01*', 'Baterias', WasteClass::NonInertNonHazardous, 10);
    }

    #[Test]
    public function cancelamento_exige_motivo(): void
    {
        $mtr = $this->issue();

        $this->expectException(DomainRuleViolationException::class);
        $mtr->cancel($this->generatorActor(), $this->t0, 'erro');
    }

    #[Test]
    public function despacho_congela_tipo_de_veiculo_e_fator_no_mtr_e_na_auditoria(): void
    {
        $mtr = $this->issue();
        $mtr->releaseEvents();

        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');

        $this->assertSame(VehicleType::Carreta, $mtr->vehicleType());
        $this->assertSame('f-carreta', $mtr->emissionFactor()?->id);

        $payload = $mtr->releaseEvents()[0]->payload;
        $this->assertSame('carreta', $payload['tipo_veiculo']);
        $this->assertSame([
            'fonte' => 'DEFRA',
            'versao' => '2025',
            'referencia' => 'HGV (all diesel) · Articulated (>33t) · Average laden',
            'wtt_kg_co2e_por_tkm' => 0.01799,
            'ttw_kg_co2e_por_tkm' => 0.07703,
        ], $payload['fator']);
    }

    #[Test]
    public function despacho_recusa_fator_de_outro_tipo_de_veiculo(): void
    {
        $mtr = $this->issue();

        $this->expectException(DomainRuleViolationException::class);
        $mtr->dispatch($this->transporterActor(), $this->t0->modify('+1 hour'), $this->vehicle(type: VehicleType::Toco), $this->carretaFactor());
    }

    #[Test]
    public function despacho_recusa_fator_que_ainda_nao_estava_vigente(): void
    {
        $mtr = $this->issue();

        $this->expectException(DomainRuleViolationException::class);
        $mtr->dispatch($this->transporterActor(), $this->t0->modify('+1 hour'), $this->vehicle(), $this->carretaFactor(validFrom: '2027-01-01'));
    }

    #[Test]
    public function mtr_emitido_ainda_nao_tem_emissao(): void
    {
        $this->assertNull($this->issue()->transportEmissions());
    }

    #[Test]
    public function em_transporte_a_emissao_e_estimada_com_o_peso_declarado(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');

        $emissions = $mtr->transportEmissions();
        $this->assertSame(2.591, $emissions?->wttKgCo2e);
        $this->assertSame(11.092, $emissions?->ttwKgCo2e);
        $this->assertFalse($mtr->emissionsAreFinal());
    }

    #[Test]
    public function recebimento_congela_as_emissoes_com_o_peso_recebido(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');
        $mtr->releaseEvents();

        $mtr->receive($this->receiverActor(), $this->t0->modify('+5 hours'), 1180.0);

        $this->assertTrue($mtr->emissionsAreFinal());
        $this->assertSame(13.454, $mtr->transportEmissions()?->totalKgCo2e());
        $this->assertSame(
            ['wtt_kg_co2e' => 2.547, 'ttw_kg_co2e' => 10.907, 'total_kg_co2e' => 13.454],
            $mtr->releaseEvents()[0]->payload['emissoes'],
        );
    }

    #[Test]
    public function mtr_reconstituido_mantem_as_emissoes_congeladas(): void
    {
        $mtr = $this->reconstitute(
            ManifestStatus::Received,
            new Dispatch($this->t0, 'ABC1234', $this->carretaFactor()),
            new Receipt($this->t0, 1000.0, new TransportEmissions(1.0, 2.0)),
        );

        $this->assertSame(3.0, $mtr->transportEmissions()?->totalKgCo2e());
        $this->assertSame(VehicleType::Carreta, $mtr->vehicleType());
    }

    /** @return array<string, array{ManifestStatus, bool, bool, ?string}> */
    public static function estadosInconsistentes(): array
    {
        return [
            'emitido com despacho' => [ManifestStatus::Issued, true, false, null],
            'em transporte sem despacho' => [ManifestStatus::InTransit, false, false, null],
            'em transporte com recebimento' => [ManifestStatus::InTransit, true, true, null],
            'recebido sem recebimento' => [ManifestStatus::Received, true, false, null],
            'recebido sem despacho' => [ManifestStatus::Received, false, true, null],
            'cancelado sem motivo' => [ManifestStatus::Cancelled, false, false, null],
            'cancelado depois do despacho' => [ManifestStatus::Cancelled, true, false, 'Coleta remarcada pelo cliente'],
            'emitido com motivo de cancelamento' => [ManifestStatus::Issued, false, false, 'Coleta remarcada pelo cliente'],
        ];
    }

    #[Test]
    #[DataProvider('estadosInconsistentes')]
    public function reconstituicao_recusa_status_que_contradiz_os_dados(ManifestStatus $status, bool $dispatched, bool $received, ?string $reason): void
    {
        $this->expectException(InconsistentManifestStateException::class);

        $this->reconstitute(
            $status,
            $dispatched ? new Dispatch($this->t0, 'ABC1234', $this->carretaFactor()) : null,
            $received ? new Receipt($this->t0, 1000.0, new TransportEmissions(1.0, 2.0)) : null,
            $reason,
        );
    }

    #[Test]
    public function so_o_gerador_emite_em_nome_proprio(): void
    {
        $this->expectException(ActionNotAllowedException::class);

        Manifest::issue(
            new Actor('outra-empresa-id', 'u-outro'),
            'id-1', '2026-000001',
            $this->partner(PartnerRole::Generator),
            $this->partner(PartnerRole::Transporter),
            $this->partner(PartnerRole::Receiver),
            [$this->paper()],
            50,
            $this->t0,
        );
    }

    #[Test]
    public function so_o_transportador_do_mtr_despacha(): void
    {
        $mtr = $this->issue();

        try {
            $mtr->dispatch($this->generatorActor(), $this->t0->modify('+1 hour'), $this->vehicle(), $this->carretaFactor());
            $this->fail('o gerador não pode despachar');
        } catch (ActionNotAllowedException) {
            $this->assertSame(ManifestStatus::Issued, $mtr->status());
        }
    }

    #[Test]
    public function so_o_destinador_do_mtr_recebe(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');

        $this->expectException(ActionNotAllowedException::class);
        $mtr->receive($this->transporterActor(), $this->t0->modify('+2 hours'), 1200.0);
    }

    #[Test]
    public function so_o_gerador_do_mtr_cancela(): void
    {
        $mtr = $this->issue();

        $this->expectException(ActionNotAllowedException::class);
        $mtr->cancel($this->receiverActor(), $this->t0, 'Destinador não aceita a carga');
    }

    #[Test]
    public function participam_do_mtr_o_gerador_o_transportador_e_o_destinador(): void
    {
        $mtr = $this->issue();

        $this->assertTrue($mtr->hasParticipant('gerador-id'));
        $this->assertTrue($mtr->hasParticipant('transportador-id'));
        $this->assertTrue($mtr->hasParticipant('destinador-id'));
        $this->assertFalse($mtr->hasParticipant('outra-empresa-id'));
    }

    #[Test]
    public function cada_evento_registra_quem_agiu(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');
        $mtr->receive($this->receiverActor(), $this->t0->modify('+2 hours'), 1200.0);

        $actors = array_map(fn ($e) => $e->actor, $mtr->releaseEvents());

        $this->assertEquals([$this->generatorActor(), $this->transporterActor(), $this->receiverActor()], $actors);
    }

    #[Test]
    public function acoes_disponiveis_dependem_do_status_e_do_papel_de_quem_consulta(): void
    {
        $mtr = $this->issue();

        $this->assertSame([ManifestTransition::Cancel], $mtr->availableTransitionsFor($this->generatorActor()));
        $this->assertSame([ManifestTransition::Dispatch], $mtr->availableTransitionsFor($this->transporterActor()));
        $this->assertSame([], $mtr->availableTransitionsFor($this->receiverActor()));
        $this->assertSame([], $mtr->availableTransitionsFor(new Actor('outra-empresa-id', 'u-outro')));

        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');
        $this->assertSame([], $mtr->availableTransitionsFor($this->generatorActor()));
        $this->assertSame([ManifestTransition::Receive], $mtr->availableTransitionsFor($this->receiverActor()));

        $mtr->receive($this->receiverActor(), $this->t0->modify('+2 hours'), 1200.0);
        foreach ([$this->generatorActor(), $this->transporterActor(), $this->receiverActor()] as $actor) {
            $this->assertSame([], $mtr->availableTransitionsFor($actor));
        }
    }

    #[Test]
    public function status_e_verificado_antes_dos_dados_da_acao(): void
    {
        $mtr = $this->issue();
        $mtr->cancel($this->generatorActor(), $this->t0, 'Coleta remarcada pelo cliente');

        foreach ([
            'despacho com veículo de outra frota' => fn () => $mtr->dispatch($this->transporterActor(), $this->t0, $this->vehicle(owner: 'outro-transportador-id'), $this->carretaFactor()),
            'cancelamento sem motivo' => fn () => $mtr->cancel($this->generatorActor(), $this->t0, ''),
        ] as $case => $action) {
            try {
                $action();
                $this->fail("{$case}: deveria ser recusado");
            } catch (InvalidTransitionException) {
                $this->addToAssertionCount(1);
            } catch (DomainRuleViolationException $e) {
                $this->fail("{$case}: recusou pelo dado ('{$e->getMessage()}') antes de recusar pelo status");
            }
        }
    }

    #[Test]
    public function papel_e_verificado_antes_do_status(): void
    {
        $mtr = $this->issue();
        $mtr->cancel($this->generatorActor(), $this->t0, 'Coleta remarcada pelo cliente');

        $this->expectException(ActionNotAllowedException::class);
        $mtr->dispatch($this->generatorActor(), $this->t0, $this->vehicle(), $this->carretaFactor());
    }

    #[Test]
    public function cada_transicao_registra_o_seu_evento(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'ABC1234');
        $mtr->receive($this->receiverActor(), $this->t0->modify('+2 hours'), 1200.0);

        $this->assertSame(
            [ManifestEvent::ISSUED, ManifestTransition::Dispatch->eventType(), ManifestTransition::Receive->eventType()],
            array_map(fn (ManifestEvent $e) => $e->type, $mtr->releaseEvents()),
        );
        $this->assertSame(3, $mtr->version());
    }

    #[Test]
    public function despacho_recusa_veiculo_de_outra_frota(): void
    {
        $mtr = $this->issue();

        $this->expectException(DomainRuleViolationException::class);
        $this->expectExceptionMessage('O veículo ABC1234 não é da frota do transportador do MTR.');
        $mtr->dispatch($this->transporterActor(), $this->t0->modify('+1 hour'), $this->vehicle(owner: 'outro-transportador-id'), $this->carretaFactor());
    }

    #[Test]
    public function despacho_recusa_veiculo_desativado(): void
    {
        $mtr = $this->issue();
        $vehicle = $this->vehicle();
        $vehicle->deactivate($this->transporterActor(), $this->t0);

        $this->expectException(DomainRuleViolationException::class);
        $this->expectExceptionMessage('O veículo ABC1234 está desativado.');
        $mtr->dispatch($this->transporterActor(), $this->t0->modify('+1 hour'), $vehicle, $this->carretaFactor());
    }

    #[Test]
    public function despacho_guarda_o_veiculo_e_congela_placa_e_tipo(): void
    {
        $mtr = $this->issue();
        $this->dispatch($mtr, $this->t0->modify('+1 hour'), 'BRA2E19');

        $this->assertSame('v-BRA2E19', $mtr->vehicleId());
        $this->assertSame('BRA2E19', $mtr->vehiclePlate());
        $this->assertSame(VehicleType::Carreta, $mtr->vehicleType());
    }

    private function generatorActor(): Actor
    {
        return new Actor('gerador-id', 'u-gerador');
    }

    private function transporterActor(): Actor
    {
        return new Actor('transportador-id', 'u-transportador');
    }

    private function receiverActor(): Actor
    {
        return new Actor('destinador-id', 'u-destinador');
    }

    private function dispatch(Manifest $mtr, DateTimeImmutable $at, string $plate): void
    {
        $mtr->dispatch($this->transporterActor(), $at, $this->vehicle($plate), $this->carretaFactor());
    }

    private function vehicle(string $plate = 'ABC1234', VehicleType $type = VehicleType::Carreta, string $owner = 'transportador-id'): Vehicle
    {
        return Vehicle::reconstitute(
            id: 'v-'.$plate,
            transporterId: $owner,
            plate: VehiclePlate::fromString($plate),
            type: $type,
            fuel: Fuel::Diesel,
            registeredAt: $this->t0->modify('-1 year'),
            deactivatedAt: null,
        );
    }

    private function carretaFactor(string $validFrom = '2025-01-01'): EmissionFactor
    {
        return new EmissionFactor(
            id: 'f-carreta',
            vehicleType: VehicleType::Carreta,
            fuel: Fuel::Diesel,
            wttKgCo2ePerTkm: 0.01799,
            ttwKgCo2ePerTkm: 0.07703,
            source: 'DEFRA',
            sourceVersion: '2025',
            sourceReference: 'HGV (all diesel) · Articulated (>33t) · Average laden',
            validFrom: new DateTimeImmutable($validFrom),
        );
    }

    private function issue(): Manifest
    {
        return Manifest::issue(
            $this->generatorActor(),
            'id-1',
            '2026-000001',
            $this->partner(PartnerRole::Generator),
            $this->partner(PartnerRole::Transporter),
            $this->partner(PartnerRole::Receiver),
            [$this->paper(), new WasteItem('17 02 03', 'Plástico', WasteClass::NonInertNonHazardous, 200)],
            120.0,
            $this->t0,
        );
    }

    private function reconstitute(ManifestStatus $status, ?Dispatch $dispatch = null, ?Receipt $receipt = null, ?string $cancellationReason = null): Manifest
    {
        return Manifest::reconstitute(
            'id-1', '2026-000001', 'g', 't', 'r', [$this->paper()], 120.0, $this->t0,
            $status, 3, $dispatch, $receipt, $cancellationReason,
        );
    }

    private function paper(): WasteItem
    {
        return new WasteItem('15 01 01', 'Embalagens de papel e cartão', WasteClass::NonInertNonHazardous, 1000);
    }

    private function partner(PartnerRole $role, bool $licensed = false): Partner
    {
        return new Partner(
            id: $role->value.'-id',
            name: ucfirst($role->value).' S.A.',
            cnpj: Cnpj::fromString('11.222.333/0001-81'),
            role: $role,
            hazardousLicense: $licensed,
        );
    }
}
