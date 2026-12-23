<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Framework\SignIn\DatabaseSessions;
use EugeneErg\Framework\SignIn\SessionTable;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Sessions\SessionRepository;
use EugeneErg\Sessions\Testing\SessionRepositoryPromises;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class MySqlSessionsTest extends StorageCase
{
    use SessionRepositoryPromises;

    #[Override]
    protected function driver(): Driver
    {
        return Driver::MySql;
    }

    #[Override]
    protected function repository(): SessionRepository
    {
        $table = new SessionTable();

        foreach ($table->create() as $statement) {
            $this->database->connection->execute($statement);
        }

        return new DatabaseSessions($this->database->connection, $table);
    }
}
