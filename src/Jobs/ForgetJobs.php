<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Jobs\Contracts\Store;

/** @internal */
#[Command('jobs:forget', 'Removes failed jobs')]
final readonly class ForgetJobs
{
    public function __construct(private Store $store) {}

    public function __invoke(ChosenJobs $chosen, Output $output): int
    {
        return (new FailedJobs($this->store))->each($chosen, $output, fn(string $id): bool => $this->store->forget($id));
    }
}
