<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Shared\Actor;

final readonly class ReceiveManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private VisibleManifests $visible,
        private Clock $clock,
        private float $weightTolerance,
    ) {}

    public function handle(Actor $by, string $manifestId, float $receivedWeightKg): Manifest
    {
        $manifest = $this->visible->get($by, $manifestId);

        $manifest->receive($by, $this->clock->now(), $receivedWeightKg, $this->weightTolerance);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
