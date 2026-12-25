<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Signals;

use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Sync\Contracts\SignalSender;
use EugeneErg\Sync\Signals;
use EugeneErg\Sync\Topics;
use Psr\Log\LoggerInterface;

/**
 * By what the signals go: what the modules have named.
 *
 * @internal
 */
final readonly class Channels
{
    /** @param array<string, SignalSender> $all that they are such is told by the check */
    public function __construct(private array $all, private ?Connection $connection) {}

    public function signals(Topics $topics, LoggerInterface $log): Signals
    {
        return new Signals($topics, $log, new Outside($this->connection, new Signals($topics, $log, ...$this->all)));
    }
}
