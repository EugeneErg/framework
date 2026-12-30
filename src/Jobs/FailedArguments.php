<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertConsole\Attributes\Option;

/** @internal */
final readonly class FailedArguments
{
    /** @param positive-int $limit */
    public function __construct(#[Option('how many, the last ones first'), A\GreaterThanOrEqual(1)] public int $limit = 20) {}
}
