<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Database;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use EugeneErg\PreparerPdo\Connection;
use Override;
use PDO;

/**
 * One connection to PostgreSQL or MySQL, for all who use this module: what they do in a transaction is done together.
 * It is opened when somebody asks for it first.
 */
final readonly class DatabaseModule implements Module
{
    #[Override]
    public function define(Definition $module): void
    {
        $module->settings(DatabaseSettings::class);
        $module->bind(Connection::class, static fn(DatabaseSettings $settings): Connection => new Connection(new PDO($settings->dsn, $settings->user, $settings->password?->reveal())));
        $module->share(Connection::class);
    }
}
