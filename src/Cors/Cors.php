<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Cors;

use Chubbyphp\Cors\CorsMiddleware;
use Chubbyphp\Cors\Negotiation\HeadersNegotiator;
use Chubbyphp\Cors\Negotiation\MethodNegotiator;
use Chubbyphp\Cors\Negotiation\Origin\AllowOriginExact;
use Chubbyphp\Cors\Negotiation\Origin\AllowOriginRegex;
use Chubbyphp\Cors\Negotiation\Origin\OriginNegotiator;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Tells a browser that the pages of these sites may read the answers.
 *
 * @internal
 */
final readonly class Cors implements MiddlewareInterface
{
    private const array METHODS = ['GET', 'HEAD', 'POST', 'PUT', 'PATCH', 'DELETE'];

    /** What a page must read to bring a file, and the number of the request, to show it with an error. */
    private const array SHOWN = ['Location', 'Tus-Resumable', 'Upload-Offset', 'Upload-Length', 'Upload-Expires', 'X-Request-Id'];

    private ?CorsMiddleware $middleware;

    /** @param list<string> $headers a page may send */
    public function __construct(ResponseFactoryInterface $responses, CorsSettings $settings, array $headers)
    {
        $this->middleware = $settings->list === [] ? null : new CorsMiddleware(
            $responses,
            new OriginNegotiator($settings->isForAll()
                ? [new AllowOriginRegex('')]
                : array_map(static fn(string $origin): AllowOriginExact => new AllowOriginExact($origin), $settings->list)),
            new MethodNegotiator(self::METHODS),
            new HeadersNegotiator($headers),
            self::SHOWN,
            allowCredentials: !$settings->isForAll(), // else any site would act for those who have signed in
        );
    }

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if ($this->middleware === null) { // the front is on the same domain
            return $handler->handle($request);
        }

        // an OPTIONS that asks for no permission is a request like any other
        $answer = $request->getMethod() === 'OPTIONS' && !$request->hasHeader('Access-Control-Request-Method')
            ? $handler->handle($request)
            : $this->middleware->process($request, $handler);

        return $answer->withAddedHeader('Vary', 'Origin'); // or a cache would give the answer for one site to another
    }
}
