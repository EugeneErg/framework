<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\Router\Caller;
use EugeneErg\Sessions\Session;
use EugeneErg\Sessions\SessionCookie;
use EugeneErg\Sessions\Sessions;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Ends the session it is asked from.
 *
 * @internal
 */
final readonly class LetOut implements RequestHandlerInterface
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie, private ResponseFactoryInterface $responses, private bool $isByCookie) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $session = Caller::of($request, Session::class);
        $this->sessions->end($session->owner, $session->id);
        $response = $this->responses->createResponse(204);

        return $this->isByCookie ? $this->cookie->clear($response) : $response;
    }
}
