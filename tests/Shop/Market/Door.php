<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Sessions\SessionCookie;
use EugeneErg\Sessions\Sessions;
use Nyholm\Psr7\Response;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** POST lets anna in, DELETE lets her out, GET says that it is open. */
final readonly class Door implements RequestHandlerInterface
{
    public function __construct(private Sessions $sessions, private SessionCookie $cookie) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        if ($request->getMethod() === 'POST') {
            return $this->cookie->write(new Response(), $this->sessions->start('anna'));
        }

        if ($request->getMethod() === 'DELETE') {
            $this->sessions->endAll('anna');
        }

        return new Response();
    }
}
