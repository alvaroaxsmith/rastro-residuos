<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Shared\Actor;

final readonly class CancelManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private VisibleManifests $visible,
        private Clock $clock,
    ) {}

    public function handle(Actor $by, string $manifestId, string $reason): Manifest
    {
        $manifest = $this->visible->get($by, $manifestId);

        $manifest->cancel($by, $this->clock->now(), $reason);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
