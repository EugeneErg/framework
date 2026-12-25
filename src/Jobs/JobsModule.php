<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use EugeneErg\Jobs\Contracts\Store;
use Override;

/** Keeps the jobs in the database, beside the data of the application. It takes the Connection some module shares. */
final readonly class JobsModule implements Module
{
    #[Override]
    public function define(Definition $module): void
    {
        $module->offer(Store::class, DatabaseStore::class);
        $module->share(Store::class);
        $module->migrations(CreateJobTable::class);
    }
}
