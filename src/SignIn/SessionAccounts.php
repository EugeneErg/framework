<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Sessions\Sessions;
use EugeneErg\Sessions\TokenSource;
use EugeneErg\Sync\Account;
use EugeneErg\Sync\Contracts\Accounts;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Tells sync who asks: the owner of the session, or a guest.
 *
 * @internal
 */
final readonly class SessionAccounts implements Accounts
{
    public function __construct(private Sessions $sessions, private TokenSource $token) {}

    #[Override]
    public function current(ServerRequestInterface $request): ?Account
    {
        $session = $this->sessions->find($this->token->read($request));

        return $session === null ? null : new Account($session->owner);
    }
}
