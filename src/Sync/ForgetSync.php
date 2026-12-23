<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use Psr\Clock\ClockInterface;

/** @internal */
#[Command('sync:forget', 'Removes what sync need not remember any more; run it every day')]
final readonly class ForgetSync
{
    public function __construct(private DatabaseJournal $journal, private DatabaseMarks $marks, private ClockInterface $clock) {}

    public function __invoke(ForgetArguments $arguments, Output $output): void
    {
        $now = $this->clock->now();
        $commands = $this->journal->forget($now->setTimestamp($now->getTimestamp() - $arguments->days * 86_400));
        $output->line("Commands and ids: {$commands}, marks: {$this->marks->forget()}.");
    }
}
