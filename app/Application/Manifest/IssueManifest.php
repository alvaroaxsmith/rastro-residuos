<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Application\Shared\IdGenerator;
use App\Application\Shared\NotFound;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Manifest\WasteClass;
use App\Domain\Manifest\WasteItem;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRepository;

final class IssueManifest
{
    public function __construct(
        private readonly ManifestRepository $manifests,
        private readonly PartnerRepository $partners,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {}

    /**
     * @param  array<int, array{ibama_code: string, description: string, class: string, quantity_kg: float|int|string}>  $items
     */
    public function handle(
        string $generatorId,
        string $transporterId,
        string $receiverId,
        array $items,
        float $distanceKm,
    ): Manifest {
        $now = $this->clock->now();

        $manifest = Manifest::issue(
            id: $this->ids->generate(),
            number: $this->manifests->nextNumber((int) $now->format('Y')),
            generator: $this->partner($generatorId),
            transporter: $this->partner($transporterId),
            receiver: $this->partner($receiverId),
            items: array_map(fn (array $i) => new WasteItem(
                ibamaCode: $i['ibama_code'],
                description: $i['description'],
                class: WasteClass::from($i['class']),
                quantityKg: (float) $i['quantity_kg'],
            ), $items),
            distanceKm: $distanceKm,
            at: $now,
        );

        $this->manifests->save($manifest);

        return $manifest;
    }

    private function partner(string $id): Partner
    {
        return $this->partners->findById($id) ?? throw NotFound::resource('Empresa', $id);
    }
}
