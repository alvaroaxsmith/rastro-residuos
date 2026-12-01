<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Application\Shared\NotFoundException;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;

/**
 * Cancela o MTR que ainda não foi despachado, registrando o motivo.
 */
final readonly class CancelManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private Clock $clock,
    ) {}

    public function handle(string $manifestId, string $reason): Manifest
    {
        $manifest = $this->manifests->findById($manifestId)
            ?? throw NotFoundException::resource('MTR', $manifestId);

        $manifest->cancel($this->clock->now(), $reason);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
