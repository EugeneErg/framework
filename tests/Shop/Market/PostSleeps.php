<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Framework\HealthCheck;
use Override;

final readonly class PostSleeps implements HealthCheck
{
    #[Override]
    public function check(): string
    {
        return 'It is night.';
    }
}
