<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Database;

use DateTimeImmutable;
use LogicException;

/**
 * A row of a table of ours: a column of another type means that the table is not the one we have described.
 *
 * @internal
 */
final readonly class Row
{
    /** @param array<string, mixed> $values */
    public function __construct(private array $values) {}

    public function text(string $column): string
    {
        return $this->textOrNull($column) ?? throw new LogicException("The column {$column} must hold a text.");
    }

    public function textOrNull(string $column): ?string
    {
        $value = $this->values[$column] ?? null;

        return $value === null || \is_string($value) ? $value : throw new LogicException("The column {$column} must hold a text.");
    }

    public function integer(string $column): int
    {
        $value = $this->values[$column] ?? null;

        return \is_int($value) ? $value : throw new LogicException("The column {$column} must hold an integer.");
    }

    public function moment(string $column): DateTimeImmutable
    {
        return $this->momentOrNull($column) ?? throw new LogicException("The column {$column} must hold a moment.");
    }

    public function momentOrNull(string $column): ?DateTimeImmutable
    {
        $value = $this->values[$column] ?? null;

        return $value === null || $value instanceof DateTimeImmutable ? $value : throw new LogicException("The column {$column} must hold a moment.");
    }
}
