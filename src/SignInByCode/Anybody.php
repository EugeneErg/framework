<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\Auths\Proof;
use EugeneErg\Auths\ValueObjects\UserId;
use Override;
use Random\RandomException;

/**
 * Everybody is let in, and nothing is known of him but the address.
 *
 * @internal
 */
final readonly class Anybody implements Users
{
    /** @throws RandomException */
    #[Override]
    public function register(Proof $proof): UserId
    {
        return new UserId(bin2hex(random_bytes(16)));
    }

    #[Override]
    public function mayEnter(UserId $user): bool
    {
        return true;
    }
}
