<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Jobs\Contracts\Store;
use Psr\Clock\ClockInterface;

/** @internal */
#[Command('jobs:retry', 'Gives failed jobs all their attempts again')]
final readonly class RetryJobs
{
    public function __construct(private Store $store, private ClockInterface $clock) {}

    public function __invoke(ChosenJobs $chosen, Output $output): int
    {
        return (new FailedJobs($this->store))->each($chosen, $output, fn(string $id): bool => $this->store->retry($id, $this->clock->now()));
    }
}
