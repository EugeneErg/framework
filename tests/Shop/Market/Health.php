<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Router\Matched;
use Nyholm\Psr7\Response;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final readonly class Health implements RequestHandlerInterface
{
    public function __construct(private Offers $offers) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, [], $this->offers::class . ' ' . (Matched::of($request)->parameters['part'] ?? ''));
    }
}
