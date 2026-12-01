<?php

declare(strict_types=1);

namespace App\Application\Manifest;

use App\Application\Shared\Clock;
use App\Application\Shared\IdGenerator;
use App\Application\Shared\NotFoundException;
use App\Application\Shared\Transaction;
use App\Domain\Manifest\Manifest;
use App\Domain\Manifest\ManifestRepository;
use App\Domain\Manifest\WasteClass;
use App\Domain\Manifest\WasteItem;
use App\Domain\Partner\Partner;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\ActionNotAllowedException;
use App\Domain\Shared\Actor;

final readonly class IssueManifest
{
    public function __construct(
        private ManifestRepository $manifests,
        private PartnerRepository $partners,
        private IdGenerator $ids,
        private Clock $clock,
        private Transaction $transaction,
    ) {}

    /** @param  array<int, array{ibama_code: string, description: string, class: string, quantity_kg: float|int|string}>  $items */
    public function handle(
        Actor $by,
        string $transporterId,
        string $receiverId,
        array $items,
        float $distanceKm,
    ): Manifest {
        $generator = $this->partner($by->partnerId);

        if ($generator->role !== PartnerRole::Generator) {
            throw ActionNotAllowedException::because('Só empresas geradoras emitem MTR.');
        }

        $now = $this->clock->now();
        $transporter = $this->partner($transporterId);
        $receiver = $this->partner($receiverId);

        return $this->transaction->run(function () use ($by, $now, $generator, $transporter, $receiver, $items, $distanceKm): Manifest {
            $manifest = Manifest::issue(
                by: $by,
                id: $this->ids->generate(),
                number: $this->manifests->reserveNumber((int) $now->format('Y')),
                generator: $generator,
                transporter: $transporter,
                receiver: $receiver,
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
        });
    }

    private function partner(string $id): Partner
    {
        return $this->partners->findById($id) ?? throw NotFoundException::resource('Empresa', $id);
    }
}
