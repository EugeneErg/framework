<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Router\Access;
use EugeneErg\Router\Caller;
use EugeneErg\Router\Decision;
use EugeneErg\Sessions\SessionCookie;
use EugeneErg\Sessions\Sessions;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/** The same as {@see SignedIn}, for the pages of a browser: the token is in a cookie their scripts do not see. */
final readonly class SignedInByCookie implements Access
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie) {}

    #[Override]
    public function decide(ServerRequestInterface $request): Caller|Decision
    {
        $session = $this->sessions->find($this->cookie->read($request));

        return $session === null ? Decision::Unauthenticated : new Caller($session);
    }
}
