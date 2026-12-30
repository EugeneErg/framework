<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Argument;
use EugeneErg\AssertConsole\Attributes\Option;
use EugeneErg\Assert\Attributes as A;

/** @internal */
final readonly class SchemaArguments
{
    /** @param positive-int $days */
    public function __construct(
        #[Argument('where it is kept')]
        public string $file = 'sync.schema.json',
        #[Option('write nothing, only tell whether the file is behind the code; for CI')]
        public bool $check = false,
        #[Option('write it even if it breaks a front that is out there')]
        public bool $accept = false,
        #[Option('how long a command is remembered, as for sync:forget'), A\GreaterThanOrEqual(1)]
        public int $days = 30,
    ) {}
}
