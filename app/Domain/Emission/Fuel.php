<?php

declare(strict_types=1);

namespace App\Domain\Emission;

/**
 * Combustível do fator de emissão. Os fatores de frete rodoviário do DEFRA
 * são só de diesel; outros combustíveis entram com uma nova fonte.
 */
enum Fuel: string
{
    case Diesel = 'diesel';
}
