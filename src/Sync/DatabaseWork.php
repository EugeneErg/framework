<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use Closure;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Enum\IsolationLevel;
use EugeneErg\Sync\Contracts\UnitOfWork;
use Override;

/** Keeps the promises of a unit of work by the transactions of the database. */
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
        // at this level the database refuses to change what others have changed since the work began
        return $this->connection->transaction(static fn(): mixed => $work(), IsolationLevel::RepeatableRead, attempts: $this->attempts);
    }

    #[Override]
    public function attempt(Closure $work): mixed
    {
        return $this->connection->transaction(static fn(): mixed => $work());
    }
}
