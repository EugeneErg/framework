<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use EugeneErg\AssertConsole\Attributes\Option;
use EugeneErg\Assert\Attributes as A;

/** @internal */
final readonly class ForgetArguments
{
    public function __construct(#[Option('how long a command is remembered: sent again later, it would be done twice'), A\GreaterThanOrEqual(1)] public int $days = 30) {}
}
