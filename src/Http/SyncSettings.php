<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertEnv\Secret;
use EugeneErg\Assert\Attributes as A;
use InvalidArgumentException;

/**
 * What sync takes from the environment. An application that gives something to sync takes it by itself.
 *
 * @internal
 */
final readonly class SyncSettings
{
    /** @throws InvalidArgumentException */
    public function __construct(#[A\From('SYNC_SECRET')] public Secret $secret)
    {
        if (\strlen($secret->reveal()) < 16) {
            throw new InvalidArgumentException('SYNC_SECRET must be at least 16 bytes long: it hides the names of the topics.');
        }
    }
}
