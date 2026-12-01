<?php

declare(strict_types=1);

namespace App\Domain\Vehicle;

use DomainException;

final class PlateAlreadyActiveException extends DomainException
{
    public static function for(VehiclePlate $plate): self
    {
        return new self("A placa {$plate->value} já está ativa em uma frota.");
    }
}
