<?php

declare(strict_types=1);

namespace App\Application\Vehicle;

use App\Application\Shared\NotFoundException;
use App\Domain\Partner\PartnerRepository;
use App\Domain\Partner\PartnerRole;
use App\Domain\Shared\ActionNotAllowedException;
use App\Domain\Shared\Actor;
use App\Domain\Vehicle\Vehicle;
use App\Domain\Vehicle\VehicleRepository;

final readonly class ListFleet
{
    public function __construct(
        private VehicleRepository $vehicles,
        private PartnerRepository $partners,
    ) {}

    /** @return Vehicle[] */
    public function handle(Actor $by): array
    {
        $company = $this->partners->findById($by->partnerId)
            ?? throw NotFoundException::resource('Empresa', $by->partnerId);

        if ($company->role !== PartnerRole::Transporter) {
            throw ActionNotAllowedException::because('Só transportadores têm frota.');
        }

        return $this->vehicles->activeFleetOf($company->id);
    }
}
