<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Database;

use EugeneErg\Framework\HealthCheck;
use EugeneErg\Preparer\Sql;
use EugeneErg\PreparerPdo\Connection;
use Override;

/** @internal */
final readonly class DatabaseHealth implements HealthCheck
{
    public function __construct(private Connection $connection) {}

    #[Override]
    public function check(): null
    {
        $this->connection->fetchOne(Sql::statement('SELECT 1 AS answer'));

        return null;
    }
}
