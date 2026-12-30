<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Unauthenticated;
use EugeneErg\Uploads\Contracts\Owners;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Who asks sync brings the files too, so its commands find them.
 *
 * @internal
 */
final readonly class AccountOwners implements Owners
{
    public function __construct(private Accounts $accounts) {}

    #[Override]
    public function of(ServerRequestInterface $request): ?string
    {
        try {
            return $this->accounts->current($request)?->id;
        } catch (Unauthenticated) {
            return null;
        }
    }
}
