<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Signals;

use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Sync\Contracts\SignalSender;
use LogicException;
use Override;

/**
 * Whoever hears a signal reads at once. Told of inside of a transaction, he would read what was before it, and nobody would
 * tell him again.
 *
 * @internal
 */
final readonly class Outside implements SignalSender
{
    public function __construct(private ?Connection $connection, private SignalSender $signals) {}

    #[Override]
    public function send(array $topics): void
    {
        if ($this->connection?->inTransaction() === true) {
            throw new LogicException('Signals::changed() is called inside of a transaction, so nobody is told: call it after that, and in a command of sync use Context::changed().');
        }

        $this->signals->send($topics);
    }
}
