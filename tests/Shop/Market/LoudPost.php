<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Jobs\Attributes\Job;

/** Shows every letter with a bell. */
final readonly class LoudPost
{
    public function __construct(public Bell $bell) {}

    #[Job('loud')]
    public function show(LoudLetter $letter): void {}
}
