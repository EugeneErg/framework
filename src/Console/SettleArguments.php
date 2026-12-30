<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Argument;
use EugeneErg\AssertConsole\Attributes\Option;

/** @internal */
final readonly class SettleArguments
{
    public function __construct(
        #[Argument('of the migration')]
        public string $name,
        #[Option('the step is done, go on from the next one; --done=false: nothing of it is done, do it again')]
        public bool $done,
    ) {}
}
