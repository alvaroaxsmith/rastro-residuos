<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Manifest\InvalidTransitionException;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestEvent;
use App\Domain\Manifest\ManifestStatus;
use App\Domain\Manifest\WasteClass;
use App\Domain\Manifest\WasteItem;
use App\Domain\Partner\Cnpj;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\DomainRuleViolationException;
use DateTimeImmutable;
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
        $mtr->dispatch($this->t0->modify('+1 hour'), 'abc-1d23');
        $mtr->receive($this->t0->modify('+5 hours'), 1180.0);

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
        $mtr->dispatch($this->t0->modify('+1 hour'), 'ABC1234');
        $mtr->releaseEvents();

        $mtr->receive($this->t0->modify('+2 hours'), 1000.0, tolerance: 0.05);

        $received = $mtr->releaseEvents()[0];
        $this->assertTrue($received->payload['divergencia_acima_do_limite']);
        $this->assertSame(16.67, $received->payload['divergencia_percentual']);
    }

    #[Test]
    public function nao_recebe_mtr_que_nao_foi_despachado(): void
    {
        $mtr = $this->issue();

        $this->expectException(InvalidTransitionException::class);
        $mtr->receive($this->t0->modify('+1 hour'), 1200.0);
    }

    #[Test]
    public function nao_cancela_mtr_em_transporte(): void
    {
        $mtr = $this->issue();
        $mtr->dispatch($this->t0->modify('+1 hour'), 'ABC1234');

        $this->expectException(InvalidTransitionException::class);
        $mtr->cancel($this->t0->modify('+2 hours'), 'Cliente desistiu da coleta');
    }

    #[Test]
    public function data_invalida_nao_altera_o_status(): void
    {
        $mtr = $this->issue();
        $mtr->dispatch($this->t0->modify('+2 hours'), 'ABC1234');

        try {
            $mtr->receive($this->t0->modify('+1 hour'), 1200.0);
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
            'id-1', '2026-000001',
            $this->partner(PartnerRole::Transporter), // deveria ser gerador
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
        $mtr->cancel($this->t0, 'erro');
    }

    private function issue(): Manifest
    {
        return Manifest::issue(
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
