<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use EugeneErg\Migrations\MigrationInterrupted;
use EugeneErg\Migrations\Migrator;
use EugeneErg\Framework\Sync\DatabaseMarks;
use EugeneErg\Framework\Sync\CreateSyncTables;
use EugeneErg\Sync\Reading\Fingerprint;
use JsonException;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
abstract class MigrationsCase extends TestCase
{
    abstract protected function driver(): Driver;

    /**
     * @throws JsonException
     * @throws MigrationInterrupted
     */
    final public function testTheTablesAreMade(): void
    {
        $database = new Database($this->driver());
        $database->clear();
        $migrator = new Migrator($database->connection, new Watch(), [new CreateSyncTables($database->tables)]);

        self::assertSame(['sync:tables'], $migrator->migrate());
        self::assertSame([], $migrator->migrate());

        $marks = new DatabaseMarks($database->connection, $database->tables, new Watch());
        $marks->save('m', new Fingerprint('scope', 'root', 'tail', []), 10);
        self::assertNotNull($marks->find('m'));
    }

    /**
     * When it fails, the tables are changed: write a migration of the change, and let CreateSyncTables make the old ones.
     *
     * @throws MigrationInterrupted
     */
    final public function testTheFirstMigrationIsNotChanged(): void
    {
        $database = new Database($this->driver());
        $database->clear();

        (new Migrator($database->connection, new Watch(), [new CreateSyncTables($database->tables)]))->migrate();
        $columns = [];

        foreach (['sync_commands', 'sync_ids', 'sync_marks'] as $table) {
            $columns[$table] = array_keys($database->connection->schema()->table($table)?->getColumns() ?? []);
        }

        self::assertSame([
            'sync_commands' => ['account', 'client', 'seq', 'hash', 'content', 'created_at'],
            'sync_ids' => ['account', 'client', 'temp_id', 'type', 'real_id', 'created_at'],
            'sync_marks' => ['mark', 'scope', 'root', 'tail', 'records', 'expires_at'],
        ], $columns);
    }
}
