<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Ddl\DdlStatement;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;

/**
 * The tables where the journal and the marks are kept. The keys are of a limited length: MySQL makes no key of a text without one.
 *
 * @internal
 */
final readonly class SyncTables
{
    /** The commands of the clients: a row without content is a command which is being done. */
    public Table $commands;

    /** What became of the temporary ids; without a real one the creation was rejected. */
    public Table $ids;

    /** What the clients have got already. */
    public Table $marks;

    public function __construct(?string $schema = null)
    {
        $this->commands = (new Table('sync_commands', $schema, [
            'account' => Column::varchar(255),
            'client' => Column::varchar(64),
            'seq' => Column::bigInt(),
            'hash' => Column::text()->nullable(),
            'content' => Column::text()->nullable(),
            'created_at' => Column::timestampTz(),
        ]))->primaryKey('account', 'client', 'seq');
        $this->ids = (new Table('sync_ids', $schema, [
            'account' => Column::varchar(255),
            'client' => Column::varchar(64),
            'temp_id' => Column::varchar(255),
            'type' => Column::text(),
            'real_id' => Column::text()->nullable(),
            'created_at' => Column::timestampTz(),
        ]))->primaryKey('account', 'client', 'temp_id');
        $this->marks = (new Table('sync_marks', $schema, [
            'mark' => Column::varchar(255),
            'scope' => Column::text(),
            'root' => Column::text(),
            'tail' => Column::text(),
            'records' => Column::text(),
            'expires_at' => Column::timestampTz(),
        ]))->primaryKey('mark');
    }

    /** @return list<DdlStatement> what creates the tables in an empty database */
    public function create(): array
    {
        return [
            new CreateTable($this->commands),
            new CreateTable($this->ids),
            new CreateTable($this->marks),
            new CreateIndex('sync_commands_created_at', $this->commands, [$this->commands->created_at]),
            new CreateIndex('sync_ids_created_at', $this->ids, [$this->ids->created_at]),
            new CreateIndex('sync_marks_expires_at', $this->marks, [$this->marks->expires_at]),
        ];
    }
}
