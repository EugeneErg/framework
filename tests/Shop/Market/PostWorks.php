<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Framework\HealthCheck;
use Override;
use RuntimeException;

final readonly class PostWorks implements HealthCheck
{
    #[Override]
    public function check(): never
    {
        throw new RuntimeException('The post is closed.');
    }
}
