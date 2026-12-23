<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use Override;

final readonly class AnotherModule implements Module
{
    #[Override]
    public function define(Definition $module): void {}
}
