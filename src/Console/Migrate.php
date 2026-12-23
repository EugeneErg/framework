<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Migrations\MigrationInterrupted;
use EugeneErg\Migrations\Migrator;

/** @internal */
#[Command('migrate', 'Does the migrations that are not done yet')]
final readonly class Migrate
{
    public function __construct(private Migrator $migrator) {}

    public function __invoke(Output $output): int
    {
        try {
            $names = $this->migrator->migrate($output->line(...));
        } catch (MigrationInterrupted $exception) {
            $output->error("Step {$exception->step} of the migration {$exception->migration} was begun, and it is not known whether it is done.");
            $output->error("Look into the database, and tell it: migrate:settle {$exception->migration} --done, or --done=false to do the step again.");

            return Entry::FAILED;
        }

        $output->line($names === [] ? 'There is nothing to do.' : 'Done.');

        return 0;
    }
}
