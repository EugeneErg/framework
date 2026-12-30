<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Argument;
use EugeneErg\Assert\Attributes\Count;

/** @internal */
final readonly class AssumeArguments
{
    /** @param list<string> $names */
    public function __construct(#[Argument('of the migrations'), Count(min: 1)] public array $names) {}
}
