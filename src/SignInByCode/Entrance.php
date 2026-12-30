<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

/** @internal */
final readonly class Entrance
{
    /** @param string $token for "Authorization: Bearer ..." */
    public function __construct(public string $user, public string $token) {}
}
