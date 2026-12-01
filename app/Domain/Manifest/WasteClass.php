<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

/**
 * Classificação de resíduos sólidos (ABNT NBR 10004).
 */
enum WasteClass: string
{
    case Hazardous = 'I';        // Classe I - perigosos
    case NonInertNonHazardous = 'IIA'; // Classe II A - não perigosos, não inertes
    case InertNonHazardous = 'IIB';    // Classe II B - não perigosos, inertes

    public function isHazardous(): bool
    {
        return $this === self::Hazardous;
    }
}
