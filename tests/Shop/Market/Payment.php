<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\AssertHttp\Attributes\Path;
use EugeneErg\Assert\Attributes as A;

final readonly class Payment
{
    public function __construct(#[Path] public string $goods, #[A\Positive] public int $sum) {}
}
