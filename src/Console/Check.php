<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;

/** @internal */
#[Command('check', 'Checks how the application is put together; makes nothing and connects to nothing')]
final readonly class Check
{
    public function __construct(private App $app, private Environment $environment) {}

    public function __invoke(CheckArguments $arguments, Output $output): int
    {
        $report = $this->app->check($arguments->settings ? $this->environment : null);

        foreach ($report->problems as $problem) {
            $output->error($problem->text());
        }

        foreach ($report->unchecked as $problem) {
            $output->line("Not checked: {$problem->text()}");
        }

        if ($report->problems !== []) {
            return Entry::FAILED;
        }

        $output->line('The application is put together right.');

        return 0;
    }
}
