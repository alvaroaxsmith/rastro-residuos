<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\NotFoundException;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Shared\Actor;

final readonly class VisibleManifests
{
    public function __construct(private ManifestRepository $manifests) {}

    public function get(Actor $viewer, string $manifestId): Manifest
    {
        $manifest = $this->manifests->findById($manifestId);

        if ($manifest === null || ! $manifest->hasParticipant($viewer->partnerId)) {
            throw NotFoundException::resource('MTR', $manifestId);
        }

        return $manifest;
    }
}
