<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Domain\Manifest\Manifest;
use App\Domain\Shared\Actor;

final readonly class ShowManifest
{
    public function __construct(private VisibleManifests $visible) {}

    public function handle(Actor $viewer, string $manifestId): Manifest
    {
        return $this->visible->get($viewer, $manifestId);
    }
}
