<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Framework\Console\Entry;
use EugeneErg\Jobs\JobMethods;
use EugeneErg\Jobs\Limits;
use EugeneErg\Jobs\Worker;

/** @internal */
#[Command('jobs:work', 'Does the jobs, one after another, until it is stopped')]
final readonly class Work
{
    public function __construct(private Worker $worker, private JobMethods $methods) {}

    public function __invoke(WorkArguments $arguments, Output $output): int
    {
        foreach ($arguments->queues as $queue) {
            if ($this->methods->in($queue) === []) {
                $output->error("There are no jobs of the queue '{$queue}'.");

                return Entry::FAILED;
            }
        }

        $count = $this->worker->work(new Limits($arguments->once, $arguments->jobs, $arguments->seconds, $arguments->megabytes, $arguments->pause), $arguments->queues);
        $output->line("Jobs: {$count}.");

        return 0;
    }
}
