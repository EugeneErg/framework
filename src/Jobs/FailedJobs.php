<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use Closure;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Framework\Console\Entry;
use EugeneErg\Jobs\Contracts\Store;

/** @internal */
final readonly class FailedJobs
{
    public function __construct(private Store $store) {}

    /**
     * @param Closure(string): bool $do takes the job away from the failed ones; false when there is no such
     *
     * @return int the exit code
     */
    public function each(ChosenJobs $chosen, Output $output, Closure $do): int
    {
        if ($chosen->all === ($chosen->ids !== [])) {
            $output->error('Name the jobs, or say --all.');

            return Entry::FAILED;
        }

        $count = 0;
        $unknown = [];

        foreach ($chosen->all ? array_column($this->store->failed(PHP_INT_MAX), 'id') : $chosen->ids as $id) {
            if ($do($id)) {
                ++$count;
            } else {
                $unknown[] = $id;
            }
        }

        foreach ($unknown as $id) {
            $output->error("There is no failed job {$id}.");
        }

        $output->line("Jobs: {$count}.");

        return $unknown === [] ? 0 : Entry::FAILED;
    }
}
