<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Framework\SignIn\Limits;
use EugeneErg\Framework\SignIn\SignInTables;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
abstract class StorageCase extends TestCase
{
    protected Database $database;
    protected SignInTables $tables;
    protected Limits $limits;

    #[Override]
    protected function setUp(): void
    {
        $this->database = new Database($this->driver());
        $this->database->clear();
        $this->tables = new SignInTables();
        $this->limits = new Limits($this->database->connection, $this->tables);

        foreach ($this->tables->create() as $statement) {
            $this->database->connection->execute($statement);
        }
    }

    abstract protected function driver(): Driver;
}
