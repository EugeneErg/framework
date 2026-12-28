<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

/**
 * Which requests are told to the log as slow.
 *
 * @internal
 */
final readonly class SlowRequests
{
    /** @param float $after seconds */
    public function __construct(public float $after = 1.0) {}
}
