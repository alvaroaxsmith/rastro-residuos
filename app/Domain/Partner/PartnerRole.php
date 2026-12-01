<?php

declare(strict_types=1);

namespace App\Domain\Partner;

enum PartnerRole: string
{
    case Generator = 'gerador';
    case Transporter = 'transportador';
    case Receiver = 'destinador';
}
