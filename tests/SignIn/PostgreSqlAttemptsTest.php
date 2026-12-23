<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Auths\Password\AttemptRepositoryInterface;
use EugeneErg\Auths\Testing\AttemptPromises;
use EugeneErg\Framework\SignIn\DatabaseAttempts;
use EugeneErg\Framework\Tests\Sync\Driver;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlAttemptsTest extends StorageCase
{
    use AttemptPromises;

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }

    #[Override]
    protected function attempts(): AttemptRepositoryInterface
    {
        return new DatabaseAttempts($this->database->connection, $this->tables, $this->limits);
    }
}
