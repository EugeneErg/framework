<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Migrations\Migrator;
use LogicException;

/** @internal */
#[Command('migrate:settle', 'Tells about the step of an interrupted migration whether it is done')]
final readonly class SettleMigration
{
    public function __construct(private Migrator $migrator) {}

    public function __invoke(SettleArguments $arguments, Output $output): int
    {
        try {
            $this->migrator->settle($arguments->name, $arguments->done);
        } catch (LogicException $exception) {
            $output->error($exception->getMessage());

            return Entry::FAILED;
        }

        return 0;
    }
}
