<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Database;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use EugeneErg\PreparerAssert\AssertRowMapper;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\PreparerPdo\RowMapper;
use Override;
use PDO;

/**
 * One connection to PostgreSQL or MySQL, for all who use this module: what they do in a transaction is done together.
 * It is opened when somebody asks for it first. Rows become objects by the rules of Assert, until a module binds and
 * shares another RowMapper.
 */
final readonly class DatabaseModule implements Module
{
    #[Override]
    public function define(Definition $module): void
    {
        $module->settings(DatabaseSettings::class);
        $module->offer(RowMapper::class, AssertRowMapper::class);
        $module->bind(Connection::class, static fn(DatabaseSettings $settings, RowMapper $rows): Connection => new Connection(
            new PDO($settings->dsn, $settings->user, $settings->password?->reveal()),
            mapper: $rows,
        ));
        $module->share(Connection::class);
        $module->health(DatabaseHealth::class);
    }
}
