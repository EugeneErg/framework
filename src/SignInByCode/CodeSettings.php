<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\AssertEnv\Secret;
use EugeneErg\Assert\Attributes as A;
use InvalidArgumentException;

/** @internal */
final readonly class CodeSettings
{
    /** @throws InvalidArgumentException */
    public function __construct(#[A\From('CODE_SECRET')] public Secret $secret)
    {
        if (\strlen($secret->reveal()) < 32) {
            throw new InvalidArgumentException('CODE_SECRET must be at least 32 bytes long: six digits are found from their hash at once without it.');
        }
    }
}
