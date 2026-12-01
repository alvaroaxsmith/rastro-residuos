<?php

namespace App\Domain\Shared;

/**
 * Uma regra de negócio foi violada. Mapeada para HTTP 422.
 */
class DomainRuleViolation extends \DomainException {}
