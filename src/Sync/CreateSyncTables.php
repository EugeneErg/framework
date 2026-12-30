<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use EugeneErg\Migrations\Migration;
use Override;

/**
 * The tables as they were in the first version. When SyncTables change, this one keeps the old ones, and the change is
 * a migration of its own.
 *
 * @internal
 */
final readonly class CreateSyncTables implements Migration
{
    public function __construct(private SyncTables $tables) {}

    #[Override]
    public function name(): string
    {
        return 'sync:tables';
    }

    #[Override]
    public function steps(): array
    {
        return $this->tables->create();
    }
}
