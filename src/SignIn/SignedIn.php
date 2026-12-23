<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Router\Access;
use EugeneErg\Router\Decision;
use EugeneErg\Sessions\SessionCookie;
use EugeneErg\Sessions\Sessions;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/** An address for those who have signed in, whoever they are. */
final readonly class SignedIn implements Access
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie) {}

    #[Override]
    public function decide(ServerRequestInterface $request): Decision
    {
        return $this->sessions->find($this->cookie->read($request)) === null ? Decision::Unauthenticated : Decision::Allowed;
    }
}
