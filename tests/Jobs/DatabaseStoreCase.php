<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Jobs;

use EugeneErg\Framework\Jobs\DatabaseStore;
use EugeneErg\Framework\Jobs\JobTables;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\Testing\StorePromises;
use Override;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
abstract class DatabaseStoreCase extends TestCase
{
    use StorePromises;

    protected Database $database;

    #[Override]
    protected function setUp(): void
    {
        $this->database = new Database($this->driver());
        $this->database->clear();

        foreach ((new JobTables())->create() as $statement) {
            $this->database->connection->execute($statement);
        }
    }

    abstract protected function driver(): Driver;

    #[Override]
    private function store(): Store
    {
        return new DatabaseStore($this->database->connection, new JobTables());
    }
}
