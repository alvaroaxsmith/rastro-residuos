<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use DomainException;

/**
 * Uma regra de negócio foi violada. Mapeada para HTTP 422.
 */
class DomainRuleViolationException extends DomainException {}
