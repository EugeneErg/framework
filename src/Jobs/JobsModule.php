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
    /** @param int $lateAfter seconds: when a job has waited longer, the site is not healthy */
    public function __construct(private int $lateAfter = 600) {}

    #[Override]
    public function define(Definition $module): void
    {
        $module->offer(Store::class, DatabaseStore::class);
        $module->share(Store::class);
        $module->bind(JobsHealth::class, ['lateAfter' => $this->lateAfter]);
        $module->health(JobsHealth::class);
        $module->migrations(CreateJobTable::class);
    }
}
