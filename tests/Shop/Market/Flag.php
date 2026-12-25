<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use ArrayObject;
use EugeneErg\Sync\Contracts\SignalSender;
use Override;

/** Remembers what it was told, in a list of the test. */
final readonly class Flag implements SignalSender
{
    /** @param ArrayObject<int, string> $heard */
    public function __construct(private ArrayObject $heard) {}

    #[Override]
    public function send(array $topics): void
    {
        $this->heard->append('flag: ' . implode(',', $topics));
    }
}
