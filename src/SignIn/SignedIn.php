<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Router\Access;
use EugeneErg\Router\Caller;
use EugeneErg\Router\Decision;
use EugeneErg\Sessions\BearerToken;
use EugeneErg\Sessions\Sessions;
use Override;
use Psr\Http\Message\ServerRequestInterface;

/** For those who have signed in, whoever they are: "Authorization: Bearer ...". The handler gets their Session by {@see Caller::of()}. */
final readonly class SignedIn implements Access
{
    public function __construct(private Sessions $sessions, private BearerToken $token) {}

    #[Override]
    public function decide(ServerRequestInterface $request): Caller|Decision
    {
        $session = $this->sessions->find($this->token->read($request));

        return $session === null ? Decision::Unauthenticated : new Caller($session);
    }
}
