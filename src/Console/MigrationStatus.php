<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Migrations\Migrator;
use EugeneErg\Migrations\State;

/** @internal */
#[Command('migrate:status', 'Tells which migrations are done')]
final readonly class MigrationStatus
{
    public function __construct(private Migrator $migrator) {}

    public function __invoke(Output $output): void
    {
        foreach ($this->migrator->status() as $status) {
            $doneAt = $status->doneAt?->format('Y-m-d H:i:s');
            $output->line("{$status->name}: " . match ($status->state) {
                State::Waiting => $status->steps === 0 ? 'waits' : "waits, {$status->steps} steps are done",
                State::Done => "done {$doneAt}",
                State::Interrupted => "interrupted after {$status->steps} steps: see migrate:settle --help",
                State::Unknown => 'done, but no module has it',
            });
        }
    }
}
