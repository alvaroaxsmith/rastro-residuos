<?php

declare(strict_types=1);

namespace App\Domain\Partner;

use App\Domain\Shared\DomainRuleViolationException;

/**
 * Value object de CNPJ.
 *
 * Aceita o formato numérico tradicional e o CNPJ alfanumérico (Receita
 * Federal, a partir de julho/2026): 12 caracteres [0-9A-Z] + 2 dígitos
 * verificadores numéricos. No cálculo, cada caractere vale ord(c) - 48,
 * o que mantém o resultado idêntico para CNPJs só com números.
 */
final readonly class Cnpj
{
    private function __construct(public string $value) {}

    public static function fromString(string $raw): self
    {
        $normalized = strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $raw) ?? '');

        if (! self::isValid($normalized)) {
            throw new DomainRuleViolationException("CNPJ inválido: {$raw}");
        }

        return new self($normalized);
    }

    public static function isValid(string $cnpj): bool
    {
        if (! preg_match('/^[0-9A-Z]{12}\d{2}$/', $cnpj)) {
            return false;
        }

        // Sequências repetidas (00000000000000, 11111111111111...) passam no
        // cálculo mas não são CNPJs válidos.
        if (preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }

        $base = substr($cnpj, 0, 12);
        $first = self::checkDigit($base);
        $second = self::checkDigit($base.$first);

        return substr($cnpj, 12, 2) === $first.$second;
    }

    public static function checkDigit(string $base): string
    {
        $weights = strlen($base) === 12
            ? [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]
            : [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        $sum = 0;
        foreach (str_split($base) as $i => $char) {
            $sum += (ord($char) - 48) * $weights[$i];
        }

        $rest = $sum % 11;

        return (string) ($rest < 2 ? 0 : 11 - $rest);
    }

    public function formatted(): string
    {
        $v = $this->value;

        return sprintf(
            '%s.%s.%s/%s-%s',
            substr($v, 0, 2),
            substr($v, 2, 3),
            substr($v, 5, 3),
            substr($v, 8, 4),
            substr($v, 12, 2),
        );
    }
}
