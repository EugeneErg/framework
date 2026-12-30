<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\AssertConsole\Attributes\Argument;
use EugeneErg\AssertConsole\Attributes\Option;

/** @internal */
final readonly class ChosenJobs
{
    /** @param list<string> $ids */
    public function __construct(
        #[Argument('as jobs:failed shows them')]
        public array $ids = [],
        #[Option('all that have failed')]
        public bool $all = false,
    ) {}
}
