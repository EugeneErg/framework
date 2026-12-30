<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use Closure;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Enum\IsolationLevel;
use EugeneErg\Sync\Contracts\UnitOfWork;
use Override;

/**
 * Keeps the promises of a unit of work by the transactions of the database.
 *
 * @internal
 */
final readonly class DatabaseWork implements UnitOfWork
{
    /** @param positive-int $attempts how many times a work is begun before its conflict with others becomes a failure */
    public function __construct(private Connection $connection, private int $attempts = 5) {}

    #[Override]
    public function snapshot(Closure $work): mixed
    {
        return $this->connection->transaction(static fn(): mixed => $work(), IsolationLevel::RepeatableRead, readOnly: true);
    }

    #[Override]
    public function atomic(Closure $work): mixed
    {
        // Nobody may change unseen what the work has read. PostgreSQL refuses to write over the changes of others already
        // at REPEATABLE READ; MySQL does it silently there, and only SERIALIZABLE keeps what was read from the others.
        $isolation = $this->connection->family() === 'postgres' ? IsolationLevel::RepeatableRead : IsolationLevel::Serializable;

        return $this->connection->transaction(static fn(): mixed => $work(), $isolation, attempts: $this->attempts);
    }

    #[Override]
    public function attempt(Closure $work): mixed
    {
        return $this->connection->transaction(static fn(): mixed => $work());
    }
}
