<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Catalog;

use EugeneErg\Framework\Tests\Shop\Shared\Clock;

final readonly class NamesInDatabase implements Names
{
    public function __construct(public Clock $clock) {}
}
