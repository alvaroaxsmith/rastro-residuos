<?php

declare(strict_types=1);

namespace App\Domain\Partner;

/**
 * Papel de uma empresa na cadeia de um MTR.
 */
enum PartnerRole: string
{
    case Generator = 'gerador';
    case Transporter = 'transportador';
    case Receiver = 'destinador';
}
