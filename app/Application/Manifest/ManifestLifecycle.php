<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Application\Shared\NotFound;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;

/**
 * Casos de uso de transição do MTR: despachar, receber e cancelar.
 * Cada um carrega o agregado, delega a regra ao domínio e persiste.
 */
final class ManifestLifecycle
{
    public function __construct(
        private readonly ManifestRepository $manifests,
        private readonly Clock $clock,
        private readonly float $weightTolerance,
    ) {}

    public function dispatch(string $manifestId, string $vehiclePlate): Manifest
    {
        return $this->apply($manifestId, fn (Manifest $m) => $m->dispatch($this->clock->now(), $vehiclePlate));
    }

    public function receive(string $manifestId, float $receivedWeightKg): Manifest
    {
        return $this->apply(
            $manifestId,
            fn (Manifest $m) => $m->receive($this->clock->now(), $receivedWeightKg, $this->weightTolerance),
        );
    }

    public function cancel(string $manifestId, string $reason): Manifest
    {
        return $this->apply($manifestId, fn (Manifest $m) => $m->cancel($this->clock->now(), $reason));
    }

    /** @param callable(Manifest): void $action */
    private function apply(string $manifestId, callable $action): Manifest
    {
        $manifest = $this->manifests->findById($manifestId)
            ?? throw NotFound::resource('MTR', $manifestId);

        $action($manifest);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
