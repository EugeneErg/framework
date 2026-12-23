<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertHttp\Failures;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\Router\Refusals;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * What the router refuses, in the format of all the other errors.
 *
 * @internal
 */
final readonly class ProblemRefusals implements Refusals
{
    public function __construct(private ProblemWriter $problems) {}

    #[Override]
    public function notFound(ServerRequestInterface $request): ResponseInterface
    {
        return $this->refuse(404, $request);
    }

    #[Override]
    public function methodNotAllowed(ServerRequestInterface $request, array $methods): ResponseInterface
    {
        return $this->refuse(405, $request)->withHeader('Allow', implode(', ', $methods));
    }

    #[Override]
    public function unauthenticated(ServerRequestInterface $request): ResponseInterface
    {
        return $this->refuse(401, $request);
    }

    #[Override]
    public function forbidden(ServerRequestInterface $request): ResponseInterface
    {
        return $this->refuse(403, $request);
    }

    private function refuse(int $status, ServerRequestInterface $request): ResponseInterface
    {
        return $this->problems->write(new Problem(Failures::title($status), $status), $request);
    }
}
