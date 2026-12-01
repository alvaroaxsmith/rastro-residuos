<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Emission\EmissionFactor;
use App\Domain\Emission\TransportEmissions;
use App\Domain\Emission\VehicleType;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\ActionNotAllowedException;
use App\Domain\Shared\Actor;
use App\Domain\Shared\DomainRuleViolationException;
use App\Domain\Vehicle\Vehicle;
use DateTimeImmutable;

final class Manifest
{
    /** @var ManifestEvent[] */
    private array $pendingEvents = [];

    /** @param WasteItem[] $items */
    private function __construct(
        public readonly string $id,
        public readonly string $number,
        public readonly string $generatorId,
        public readonly string $transporterId,
        public readonly string $receiverId,
        public readonly array $items,
        public readonly float $distanceKm,
        public readonly DateTimeImmutable $issuedAt,
        private ManifestStatus $status,
        private int $version = 0,
        private ?Dispatch $dispatch = null,
        private ?Receipt $receipt = null,
        private ?string $cancellationReason = null,
    ) {}

    /** @param WasteItem[] $items */
    public static function issue(
        Actor $by,
        string $id,
        string $number,
        Partner $generator,
        Partner $transporter,
        Partner $receiver,
        array $items,
        float $distanceKm,
        DateTimeImmutable $at,
    ): self {
        $generator->mustHaveRole(PartnerRole::Generator);
        $transporter->mustHaveRole(PartnerRole::Transporter);
        $receiver->mustHaveRole(PartnerRole::Receiver);

        if ($by->partnerId !== $generator->id) {
            throw ActionNotAllowedException::because('Só o próprio gerador pode emitir o MTR.');
        }

        if ($items === []) {
            throw new DomainRuleViolationException('O MTR precisa de pelo menos um resíduo.');
        }

        if ($distanceKm <= 0) {
            throw new DomainRuleViolationException('A distância do transporte deve ser maior que zero.');
        }

        $hasHazardous = array_filter($items, fn (WasteItem $i) => $i->class->isHazardous()) !== [];

        if ($hasHazardous) {
            foreach ([$transporter, $receiver] as $partner) {
                if (! $partner->hazardousLicense) {
                    throw new DomainRuleViolationException(
                        "A empresa {$partner->name} não possui licença para resíduos perigosos (Classe I)."
                    );
                }
            }
        }

        $manifest = new self(
            id: $id,
            number: $number,
            generatorId: $generator->id,
            transporterId: $transporter->id,
            receiverId: $receiver->id,
            items: array_values($items),
            distanceKm: $distanceKm,
            issuedAt: $at,
            status: ManifestStatus::Issued,
        );

        $manifest->record(ManifestEvent::ISSUED, $at, [
            'numero' => $number,
            'peso_total_kg' => $manifest->totalWeightKg(),
            'contem_perigosos' => $hasHazardous,
        ], $by);

        return $manifest;
    }

    /** @param WasteItem[] $items */
    public static function reconstitute(
        string $id,
        string $number,
        string $generatorId,
        string $transporterId,
        string $receiverId,
        array $items,
        float $distanceKm,
        DateTimeImmutable $issuedAt,
        ManifestStatus $status,
        int $version,
        ?Dispatch $dispatch,
        ?Receipt $receipt,
        ?string $cancellationReason,
    ): self {
        $consistent = match ($status) {
            ManifestStatus::Issued => $dispatch === null && $receipt === null && $cancellationReason === null,
            ManifestStatus::InTransit => $dispatch !== null && $receipt === null && $cancellationReason === null,
            ManifestStatus::Received => $dispatch !== null && $receipt !== null && $cancellationReason === null,
            ManifestStatus::Cancelled => $dispatch === null && $receipt === null && $cancellationReason !== null,
        };

        if (! $consistent) {
            throw InconsistentManifestStateException::of($id, $status);
        }

        return new self(
            $id, $number, $generatorId, $transporterId, $receiverId, $items, $distanceKm, $issuedAt,
            $status, $version, $dispatch, $receipt, $cancellationReason,
        );
    }

    public function dispatch(
        Actor $by,
        DateTimeImmutable $at,
        Vehicle $vehicle,
        EmissionFactor $emissionFactor,
    ): void {
        $this->assertAllowed(ManifestTransition::Dispatch, $by);

        $plate = $vehicle->plate->value;

        if ($vehicle->transporterId !== $this->transporterId) {
            throw new DomainRuleViolationException("O veículo {$plate} não é da frota do transportador do MTR.");
        }

        if (! $vehicle->isActive()) {
            throw new DomainRuleViolationException("O veículo {$plate} está desativado.");
        }

        if ($at < $this->issuedAt) {
            throw new DomainRuleViolationException('O despacho não pode ser anterior à emissão do MTR.');
        }

        if ($emissionFactor->vehicleType !== $vehicle->type) {
            throw new DomainRuleViolationException('O fator de emissão não corresponde ao tipo de veículo do despacho.');
        }

        if ($emissionFactor->validFrom > $at) {
            throw new DomainRuleViolationException('O fator de emissão ainda não estava vigente na data do despacho.');
        }

        $this->dispatch = new Dispatch($at, $plate, $emissionFactor, $vehicle->id);

        $this->complete(ManifestTransition::Dispatch, $by, $at, [
            'placa' => $plate,
            'tipo_veiculo' => $vehicle->type->value,
            'fator' => [
                'fonte' => $emissionFactor->source,
                'versao' => $emissionFactor->sourceVersion,
                'referencia' => $emissionFactor->sourceReference,
                'wtt_kg_co2e_por_tkm' => $emissionFactor->wttKgCo2ePerTkm,
                'ttw_kg_co2e_por_tkm' => $emissionFactor->ttwKgCo2ePerTkm,
            ],
        ]);
    }

    public function receive(Actor $by, DateTimeImmutable $at, float $receivedWeightKg, float $tolerance = 0.05): void
    {
        $this->assertAllowed(ManifestTransition::Receive, $by);

        if ($receivedWeightKg <= 0) {
            throw new DomainRuleViolationException('O peso recebido deve ser maior que zero.');
        }

        $dispatch = $this->dispatch ?? throw InconsistentManifestStateException::of($this->id, $this->status);

        if ($at < $dispatch->at) {
            throw new DomainRuleViolationException('O recebimento não pode ser anterior ao despacho.');
        }

        $emissions = $dispatch->emissionFactor->emissionsFor($receivedWeightKg, $this->distanceKm);
        $this->receipt = new Receipt($at, $receivedWeightKg, $emissions);
        $divergence = $this->weightDivergence();

        $this->complete(ManifestTransition::Receive, $by, $at, [
            'peso_recebido_kg' => $receivedWeightKg,
            'divergencia_percentual' => round($divergence * 100, 2),
            'divergencia_acima_do_limite' => $divergence > $tolerance,
            'emissoes' => [
                'wtt_kg_co2e' => $emissions->wttKgCo2e,
                'ttw_kg_co2e' => $emissions->ttwKgCo2e,
                'total_kg_co2e' => $emissions->totalKgCo2e(),
            ],
        ]);
    }

    public function cancel(Actor $by, DateTimeImmutable $at, string $reason): void
    {
        $this->assertAllowed(ManifestTransition::Cancel, $by);

        if (mb_strlen(trim($reason)) < 10) {
            throw new DomainRuleViolationException('Informe o motivo do cancelamento (mínimo de 10 caracteres).');
        }

        $this->cancellationReason = trim($reason);

        $this->complete(ManifestTransition::Cancel, $by, $at, ['motivo' => $this->cancellationReason]);
    }

    public function totalWeightKg(): float
    {
        return array_sum(array_map(fn (WasteItem $i) => $i->quantityKg, $this->items));
    }

    public function weightDivergence(): float
    {
        if ($this->receipt === null) {
            return 0.0;
        }

        return abs($this->receipt->weightKg - $this->totalWeightKg()) / $this->totalWeightKg();
    }

    public function status(): ManifestStatus
    {
        return $this->status;
    }

    public function dispatchedAt(): ?DateTimeImmutable
    {
        return $this->dispatch?->at;
    }

    public function vehicleId(): ?string
    {
        return $this->dispatch?->vehicleId;
    }

    public function vehiclePlate(): ?string
    {
        return $this->dispatch?->vehiclePlate;
    }

    public function receivedAt(): ?DateTimeImmutable
    {
        return $this->receipt?->at;
    }

    public function receivedWeightKg(): ?float
    {
        return $this->receipt?->weightKg;
    }

    public function cancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function vehicleType(): ?VehicleType
    {
        return $this->dispatch?->emissionFactor->vehicleType;
    }

    public function emissionFactor(): ?EmissionFactor
    {
        return $this->dispatch?->emissionFactor;
    }

    public function transportEmissions(): ?TransportEmissions
    {
        return $this->receipt->emissions
            ?? $this->dispatch?->emissionFactor->emissionsFor($this->totalWeightKg(), $this->distanceKm);
    }

    public function emissionsAreFinal(): bool
    {
        return $this->receipt !== null;
    }

    /** @return ManifestEvent[] */
    public function releaseEvents(): array
    {
        $events = $this->pendingEvents;
        $this->pendingEvents = [];

        return $events;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function hasParticipant(string $partnerId): bool
    {
        return in_array($partnerId, [$this->generatorId, $this->transporterId, $this->receiverId], true);
    }

    /** @return ManifestTransition[] */
    public function availableTransitionsFor(Actor $viewer): array
    {
        return array_values(array_filter(
            ManifestTransition::cases(),
            fn (ManifestTransition $t) => $t->source() === $this->status && $this->isPerformer($viewer, $t),
        ));
    }

    public function assertAllowed(ManifestTransition $transition, Actor $by): void
    {
        if (! $this->isPerformer($by, $transition)) {
            throw ActionNotAllowedException::because($transition->notAllowedMessage());
        }

        if ($this->status !== $transition->source()) {
            throw InvalidTransitionException::of($transition, $this->status);
        }
    }

    /** @param array<string, mixed> $payload */
    private function complete(ManifestTransition $transition, Actor $by, DateTimeImmutable $at, array $payload): void
    {
        $this->status = $transition->target();
        $this->record($transition->eventType(), $at, $payload, $by);
    }

    private function isPerformer(Actor $actor, ManifestTransition $transition): bool
    {
        return $actor->partnerId === match ($transition->performedBy()) {
            PartnerRole::Generator => $this->generatorId,
            PartnerRole::Transporter => $this->transporterId,
            PartnerRole::Receiver => $this->receiverId,
        };
    }

    /** @param array<string, mixed> $payload */
    private function record(string $type, DateTimeImmutable $at, array $payload, Actor $by): void
    {
        $this->pendingEvents[] = new ManifestEvent($type, $at, $payload, $by);
        $this->version++;
    }
}
