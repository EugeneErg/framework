<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use DateTimeInterface;
use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Jobs\Contracts\Store;

/** @internal */
#[Command('jobs:failed', 'Tells of the jobs that have failed and wait for you')]
final readonly class ShowFailed
{
    public function __construct(private Store $store) {}

    public function __invoke(FailedArguments $arguments, Output $output): void
    {
        $failed = $this->store->failed($arguments->limit);

        foreach ($failed as $job) {
            $output->line("{$job->id}  {$job->failedAt->format(DateTimeInterface::ATOM)}  {$job->name} {$job->arguments}");
            $output->line("  attempts: {$job->attempts}, {$job->error}");
        }

        if ($failed === []) {
            $output->line('None has failed.');
        }
    }
}
