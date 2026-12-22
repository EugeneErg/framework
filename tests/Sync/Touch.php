<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use EugeneErg\Sync\Attributes\KeyOf;

final readonly class Touch
{
    /** @param int $slowly milliseconds to think in the middle of the work */
    public function __construct(#[KeyOf(CounterView::class)] public int $id, public string $title, public int $slowly = 0) {}
}
