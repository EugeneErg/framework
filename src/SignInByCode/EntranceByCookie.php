<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

/**
 * The token is in the cookie only: a script of the page must not see it.
 *
 * @internal
 */
final readonly class EntranceByCookie
{
    public function __construct(public string $user) {}
}
