<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use DomainException;
use EugeneErg\Framework\Http\Requests;
use Nyholm\Psr7\Response;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Takes a payment; it is broken for 13, and has no such goods for 404. */
final readonly class Till implements RequestHandlerInterface
{
    public function __construct(private Requests $requests) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $payment = $this->requests->read($request, Payment::class);

        return match ($payment->sum) {
            13 => throw new DomainException('It is broken.', previous: new DomainException('No paper.')),
            404 => throw new NoSuchGoods('There is no 404.'),
            default => new Response(200, [], "{$payment->goods} {$payment->sum}"),
        };
    }
}
