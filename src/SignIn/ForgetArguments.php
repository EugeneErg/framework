<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\AssertConsole\Attributes\Option;
use EugeneErg\Assert\Attributes as A;

/** @internal */
final readonly class ForgetArguments
{
    public function __construct(#[Option('how long the attempts are kept: longer than the time any of your limits looks back'), A\GreaterThanOrEqual(1)] public int $days = 2) {}
}
