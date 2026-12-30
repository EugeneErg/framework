<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Ddl\DdlStatement;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;

/**
 * The table where the jobs wait.
 *
 * @internal
 */
final readonly class JobTables
{
    /**
     * "place" is made of the key while the job waits, and is its id when it has no key, is taken or has failed: so one
     * waiting job has a key, and any number of the others. It is the only unique key: MySQL replaces a row by any of
     * them, and must not choose. "at" is when it may be taken: the time of a waiting one, or the end of
     * the time of a taken one.
     */
    public Table $jobs;

    public function __construct(?string $schema = null)
    {
        $this->jobs = (new Table('jobs', $schema, [
            'id' => Column::varchar(32),
            'name' => Column::varchar(100),
            'arguments' => Column::text(),
            'job_key' => Column::text()->nullable(),
            'place' => Column::varchar(64),
            'at' => Column::timestampTz(),
            'token' => Column::varchar(32)->nullable(),
            'attempts' => Column::integer(),
            'error' => Column::text()->nullable(),
            'failed_at' => Column::timestampTz()->nullable(),
        ]))->primaryKey('name', 'place');
    }

    /** @return list<DdlStatement> what creates the table in an empty database */
    public function create(): array
    {
        return [
            new CreateTable($this->jobs),
            new CreateIndex('jobs_id', $this->jobs, [$this->jobs->id]),
            new CreateIndex('jobs_at', $this->jobs, [$this->jobs->at]),
        ];
    }
}
