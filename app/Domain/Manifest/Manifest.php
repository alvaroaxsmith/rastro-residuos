<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Emission\EmissionFactor;
use App\Domain\Emission\TransportEmissions;
use App\Domain\Emission\VehicleType;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\DomainRuleViolationException;
use DateTimeImmutable;

/**
 * Manifesto de Transporte de Resíduos (MTR) — raiz do agregado.
 *
 * Toda mudança de estado passa por um método com nome de negócio
 * (issue, dispatch, receive, cancel), valida as regras e registra um
 * ManifestEvent para auditoria.
 */
final class Manifest
{
    /** @var ManifestEvent[] eventos ainda não persistidos */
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
        private ?DateTimeImmutable $dispatchedAt = null,
        private ?string $vehiclePlate = null,
        private ?DateTimeImmutable $receivedAt = null,
        private ?float $receivedWeightKg = null,
        private ?string $cancellationReason = null,
        private ?VehicleType $vehicleType = null,
        private ?EmissionFactor $emissionFactor = null,
        private ?TransportEmissions $transportEmissions = null,
    ) {}

    /** @param WasteItem[] $items */
    public static function issue(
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
        ]);

        return $manifest;
    }

    /**
     * Recria o agregado a partir da persistência, sem gerar novos eventos.
     *
     * @param  WasteItem[]  $items
     */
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
        ?DateTimeImmutable $dispatchedAt,
        ?string $vehiclePlate,
        ?DateTimeImmutable $receivedAt,
        ?float $receivedWeightKg,
        ?string $cancellationReason,
        ?VehicleType $vehicleType = null,
        ?EmissionFactor $emissionFactor = null,
        ?TransportEmissions $transportEmissions = null,
    ): self {
        return new self(
            $id, $number, $generatorId, $transporterId, $receiverId, $items, $distanceKm,
            $issuedAt, $status, $dispatchedAt, $vehiclePlate, $receivedAt, $receivedWeightKg, $cancellationReason,
            $vehicleType, $emissionFactor, $transportEmissions,
        );
    }

    /**
     * Despacha o MTR e congela o fator de emissão do veículo: mudanças
     * posteriores na tabela de fatores não alteram este MTR.
     */
    public function dispatch(
        DateTimeImmutable $at,
        string $vehiclePlate,
        VehicleType $vehicleType,
        EmissionFactor $emissionFactor,
    ): void {
        $plate = strtoupper(str_replace(['-', ' '], '', $vehiclePlate));

        // Placa antiga (ABC1234) ou Mercosul (ABC1D23).
        if (! preg_match('/^[A-Z]{3}\d[A-Z0-9]\d{2}$/', $plate)) {
            throw new DomainRuleViolationException("Placa de veículo inválida: {$vehiclePlate}.");
        }

        $this->guardTransition(ManifestStatus::InTransit);

        if ($at < $this->issuedAt) {
            throw new DomainRuleViolationException('O despacho não pode ser anterior à emissão do MTR.');
        }

        if ($emissionFactor->vehicleType !== $vehicleType) {
            throw new DomainRuleViolationException('O fator de emissão não corresponde ao tipo de veículo do despacho.');
        }

        if ($emissionFactor->validFrom > $at) {
            throw new DomainRuleViolationException('O fator de emissão ainda não estava vigente na data do despacho.');
        }

        $this->transitionTo(ManifestStatus::InTransit);
        $this->dispatchedAt = $at;
        $this->vehiclePlate = $plate;
        $this->vehicleType = $vehicleType;
        $this->emissionFactor = $emissionFactor;

        $this->record(ManifestEvent::DISPATCHED, $at, [
            'placa' => $plate,
            'tipo_veiculo' => $vehicleType->value,
            'fator' => [
                'fonte' => $emissionFactor->source,
                'versao' => $emissionFactor->sourceVersion,
                'referencia' => $emissionFactor->sourceReference,
                'wtt_kg_co2e_por_tkm' => $emissionFactor->wttKgCo2ePerTkm,
                'ttw_kg_co2e_por_tkm' => $emissionFactor->ttwKgCo2ePerTkm,
            ],
        ]);
    }

    /**
     * @param  float  $tolerance  divergência máxima aceita (0.05 = 5%) antes de sinalizar
     */
    public function receive(DateTimeImmutable $at, float $receivedWeightKg, float $tolerance = 0.05): void
    {
        if ($receivedWeightKg <= 0) {
            throw new DomainRuleViolationException('O peso recebido deve ser maior que zero.');
        }

        $this->guardTransition(ManifestStatus::Received);

        if ($this->dispatchedAt !== null && $at < $this->dispatchedAt) {
            throw new DomainRuleViolationException('O recebimento não pode ser anterior ao despacho.');
        }

        $this->transitionTo(ManifestStatus::Received);
        $this->receivedAt = $at;
        $this->receivedWeightKg = $receivedWeightKg;

        $divergence = $this->weightDivergence();
        $payload = [
            'peso_recebido_kg' => $receivedWeightKg,
            'divergencia_percentual' => round($divergence * 100, 2),
            'divergencia_acima_do_limite' => $divergence > $tolerance,
        ];

        if ($this->emissionFactor !== null) {
            $this->transportEmissions = $this->emissionFactor->emissionsFor($receivedWeightKg, $this->distanceKm);
            $payload['emissoes'] = [
                'wtt_kg_co2e' => $this->transportEmissions->wttKgCo2e,
                'ttw_kg_co2e' => $this->transportEmissions->ttwKgCo2e,
                'total_kg_co2e' => $this->transportEmissions->totalKgCo2e(),
            ];
        }

        $this->record(ManifestEvent::RECEIVED, $at, $payload);
    }

    public function cancel(DateTimeImmutable $at, string $reason): void
    {
        if (mb_strlen(trim($reason)) < 10) {
            throw new DomainRuleViolationException('Informe o motivo do cancelamento (mínimo de 10 caracteres).');
        }

        $this->transitionTo(ManifestStatus::Cancelled);
        $this->cancellationReason = trim($reason);

        $this->record(ManifestEvent::CANCELLED, $at, ['motivo' => $this->cancellationReason]);
    }

    public function totalWeightKg(): float
    {
        return array_sum(array_map(fn (WasteItem $i) => $i->quantityKg, $this->items));
    }

    /** Divergência relativa entre peso declarado e recebido (0.1 = 10%). */
    public function weightDivergence(): float
    {
        if ($this->receivedWeightKg === null) {
            return 0.0;
        }

        return abs($this->receivedWeightKg - $this->totalWeightKg()) / $this->totalWeightKg();
    }

    public function status(): ManifestStatus
    {
        return $this->status;
    }

    public function dispatchedAt(): ?DateTimeImmutable
    {
        return $this->dispatchedAt;
    }

    public function vehiclePlate(): ?string
    {
        return $this->vehiclePlate;
    }

    public function receivedAt(): ?DateTimeImmutable
    {
        return $this->receivedAt;
    }

    public function receivedWeightKg(): ?float
    {
        return $this->receivedWeightKg;
    }

    public function cancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function vehicleType(): ?VehicleType
    {
        return $this->vehicleType;
    }

    public function emissionFactor(): ?EmissionFactor
    {
        return $this->emissionFactor;
    }

    /**
     * Emissões do transporte: congeladas no recebimento; antes disso, uma
     * estimativa com o peso declarado; nulas enquanto não houver veículo.
     */
    public function transportEmissions(): ?TransportEmissions
    {
        if ($this->transportEmissions !== null) {
            return $this->transportEmissions;
        }

        return $this->emissionFactor?->emissionsFor($this->totalWeightKg(), $this->distanceKm);
    }

    public function emissionsAreFinal(): bool
    {
        return $this->transportEmissions !== null;
    }

    /**
     * Entrega os eventos gerados desde a última persistência e limpa a fila.
     *
     * @return ManifestEvent[]
     */
    public function releaseEvents(): array
    {
        $events = $this->pendingEvents;
        $this->pendingEvents = [];

        return $events;
    }

    private function guardTransition(ManifestStatus $next): void
    {
        if (! $this->status->canTransitionTo($next)) {
            throw InvalidTransitionException::between($this->status, $next);
        }
    }

    private function transitionTo(ManifestStatus $next): void
    {
        $this->guardTransition($next);
        $this->status = $next;
    }

    /** @param array<string, mixed> $payload */
    private function record(string $type, DateTimeImmutable $at, array $payload): void
    {
        $this->pendingEvents[] = new ManifestEvent($type, $at, $payload);
    }
}
