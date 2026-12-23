<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Commands\Context;

final readonly class Desk
{
    #[Command('close')]
    public function close(Context $context): void
    {
        $context->nothingChanged();
    }
}
