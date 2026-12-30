<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\Marks;
use EugeneErg\Sync\Contracts\UnitOfWork;
use Override;

/** Keeps what sync has to remember in the database, beside the data of the application. It takes the Connection some module shares. */
final readonly class SyncModule implements Module
{
    #[Override]
    public function define(Definition $module): void
    {
        $module->offer(UnitOfWork::class, DatabaseWork::class);
        $module->offer(Journal::class, DatabaseJournal::class);
        $module->offer(Marks::class, DatabaseMarks::class);
        $module->migrations(CreateSyncTables::class);
        $module->commands(ForgetSync::class);
    }
}
