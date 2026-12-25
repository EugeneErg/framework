<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;

/** Remembers what was told to the log. */
final class Journal extends AbstractLogger
{
    /** @var list<string> */
    public array $lines = [];

    /** @param mixed[] $context */
    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->lines[] = (string) $message;
    }
}
