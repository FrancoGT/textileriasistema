<?php

declare(strict_types=1);

namespace App\Validator;

/** Rules that several services apply to submitted values. $message is shown to the user. */
final class InputRules
{
    /** @param list<array{0: string, 1: string, ...}> $choices the first column is the code */
    public static function assertChoice(string $value, array $choices, string $message): void
    {
        if (!\in_array($value, array_column($choices, 0), true)) {
            throw new \DomainException($message);
        }
    }

    /** Accepts existing dates written as yyyy-mm-dd. */
    public static function assertDate(string $value, string $message): void
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (false === $date || $date->format('Y-m-d') !== $value) {
            throw new \DomainException($message);
        }
    }
}
