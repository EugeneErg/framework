<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Ddl\DdlStatement;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;

/**
 * Where the sessions are kept: only the hashes of their tokens.
 *
 * @internal
 */
final readonly class SessionTable
{
    public Table $sessions;

    public function __construct()
    {
        $this->sessions = new Table('auth_sessions', columns: [
            'id' => Column::varchar(64)->primaryKey(),
            'owner' => Column::varchar(255),
            'origin' => Column::text()->nullable(),
            'started_at' => Column::timestampTz(),
            'seen_at' => Column::timestampTz(),
            'expires_at' => Column::timestampTz(),
        ]);
    }

    /** @return list<DdlStatement> */
    public function create(): array
    {
        return [
            new CreateTable($this->sessions),
            new CreateIndex('auth_sessions_owner', $this->sessions, [$this->sessions->owner]),
            new CreateIndex('auth_sessions_expires_at', $this->sessions, [$this->sessions->expires_at]),
        ];
    }
}
