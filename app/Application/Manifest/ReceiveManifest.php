<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Application\Shared\NotFoundException;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;

/**
 * Registra o recebimento do MTR no destinador, sinalizando divergência de
 * peso acima da tolerância.
 */
final readonly class ReceiveManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private Clock $clock,
        private float $weightTolerance,
    ) {}

    public function handle(string $manifestId, float $receivedWeightKg): Manifest
    {
        $manifest = $this->manifests->findById($manifestId)
            ?? throw NotFoundException::resource('MTR', $manifestId);

        $manifest->receive($this->clock->now(), $receivedWeightKg, $this->weightTolerance);
        $this->manifests->save($manifest);

        return $manifest;
    }
}
