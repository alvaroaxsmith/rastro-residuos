<?php

declare(strict_types=1);

namespace App\Domain\Manifest;

use App\Domain\Partner\PartnerRole;

enum ManifestTransition
{
    case Dispatch;
    case Receive;
    case Cancel;

    public function source(): ManifestStatus
    {
        return match ($this) {
            self::Dispatch, self::Cancel => ManifestStatus::Issued,
            self::Receive => ManifestStatus::InTransit,
        };
    }

    public function target(): ManifestStatus
    {
        return match ($this) {
            self::Dispatch => ManifestStatus::InTransit,
            self::Receive => ManifestStatus::Received,
            self::Cancel => ManifestStatus::Cancelled,
        };
    }

    public function performedBy(): PartnerRole
    {
        return match ($this) {
            self::Dispatch => PartnerRole::Transporter,
            self::Receive => PartnerRole::Receiver,
            self::Cancel => PartnerRole::Generator,
        };
    }

    public function eventType(): string
    {
        return match ($this) {
            self::Dispatch => ManifestEvent::DISPATCHED,
            self::Receive => ManifestEvent::RECEIVED,
            self::Cancel => ManifestEvent::CANCELLED,
        };
    }

    public function notAllowedMessage(): string
    {
        return match ($this) {
            self::Dispatch => 'Só o transportador do MTR pode despachá-lo.',
            self::Receive => 'Só o destinador do MTR pode registrar o recebimento.',
            self::Cancel => 'Só o gerador do MTR pode cancelá-lo.',
        };
    }
}
