<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Health;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Framework\Console\Entry;
use EugeneErg\Framework\Modules\HealthChecks;

/** @internal */
#[Command('health', 'Tells whether the site works, and what is wrong')]
final readonly class TellHealth
{
    public function __construct(private HealthChecks $checks) {}

    public function __invoke(Output $output): int
    {
        $findings = $this->checks->findings();
        $code = 0;

        foreach ($findings as $finding) {
            if ($finding->reason === null) {
                $output->line("Look at it. {$finding->text()}");
            } else {
                $output->error($finding->text());
                $code = Entry::FAILED;
            }
        }

        if ($findings === []) {
            $output->line('All is well.');
        }

        return $code;
    }
}
