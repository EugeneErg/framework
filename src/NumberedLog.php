<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use Override;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

/** Adds the number of the request to every line of another log, as "request" in its context. */
final class NumberedLog extends AbstractLogger
{
    public function __construct(private readonly LoggerInterface $log, private readonly RequestNumber $number) {}

    /**
     * @param mixed        $level
     * @param array<mixed> $context
     */
    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $number = $this->number->current();
        $this->log->log($level, $message, $number === null ? $context : $context + ['request' => $number]);
    }
}
