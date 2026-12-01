<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Application\Shared\NotFoundException;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;

/**
 * Despacha o MTR: registra a placa do veículo e inicia o transporte.
 */
final readonly class DispatchManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private Clock $clock,
    ) {}

    public function handle(string $manifestId, string $vehiclePlate): Manifest
    {
        $manifest = $this->manifests->findById($manifestId)
            ?? throw NotFoundException::resource('MTR', $manifestId);

        $manifest->dispatch($this->clock->now(), $vehiclePlate);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
