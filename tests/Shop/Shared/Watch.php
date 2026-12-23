<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Shared;

use DateTimeImmutable;
use Override;
use Psr\Clock\ClockInterface;

final readonly class Watch implements ClockInterface
{
    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-01-02 03:04:05+00');
    }
}
