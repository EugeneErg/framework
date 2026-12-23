<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Shared;

use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Accounts;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/** Who asks is written in a header. */
final readonly class Users implements Accounts
{
    #[Override]
    public function current(ServerRequestInterface $request): ?Account
    {
        $name = $request->getHeaderLine('User');

        return $name === '' ? null : new Account($name);
    }
}
