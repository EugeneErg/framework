<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Option;

/** @internal */
final readonly class CheckArguments
{
    public function __construct(#[Option('check the values of the environment too')] public bool $settings = false) {}
}
