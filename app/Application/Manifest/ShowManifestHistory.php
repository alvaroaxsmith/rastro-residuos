<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Domain\Manifest\ManifestEvent;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Shared\Actor;

final readonly class ShowManifestHistory
{
    public function __construct(
        private VisibleManifests $visible,
        private ManifestRepository $manifests,
    ) {}

    /** @return ManifestEvent[] */
    public function handle(Actor $viewer, string $manifestId): array
    {
        $this->visible->get($viewer, $manifestId);

        return $this->manifests->history($manifestId);
    }
}
