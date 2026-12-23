<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Psr\Clock\ClockInterface;

/** The time of the server, in UTC. An application takes it when none of its modules binds a clock of its own. */
final readonly class SystemClock implements ClockInterface
{
    #[Override]
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable(timezone: new DateTimeZone('UTC'));
    }
}
