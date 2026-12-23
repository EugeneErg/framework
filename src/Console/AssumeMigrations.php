<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Migrations\Migrator;
use LogicException;

/** @internal */
#[Command('migrate:assume', 'Writes down as done what the database has already, and does nothing of it')]
final readonly class AssumeMigrations
{
    public function __construct(private Migrator $migrator) {}

    public function __invoke(AssumeArguments $arguments, Output $output): int
    {
        try {
            $this->migrator->assume(...$arguments->names);
        } catch (LogicException $exception) {
            $output->error($exception->getMessage());

            return Entry::FAILED;
        }

        return 0;
    }
}
