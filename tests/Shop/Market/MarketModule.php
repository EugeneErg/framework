<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use Closure;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use Override;

final readonly class MarketModule implements Module
{
    /** @param null|Closure(Definition): void $define */
    public function __construct(private ?Closure $define = null) {}

    #[Override]
    public function define(Definition $module): void
    {
        if ($this->define !== null) {
            ($this->define)($module);
        }
    }
}
