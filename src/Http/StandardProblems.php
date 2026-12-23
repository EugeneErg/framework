<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertHttp\Output;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertHttp\Psr\ResponseWriter;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/** application/problem+json of RFC 9457. */
final readonly class StandardProblems implements ProblemWriter
{
    public function __construct(private ResponseFactoryInterface $responses, private StreamFactoryInterface $streams) {}

    #[Override]
    public function write(Problem $problem, ServerRequestInterface $request): ResponseInterface
    {
        return (new ResponseWriter($this->responses, $this->streams))
            ->write(Output::of($problem), $problem->status)
            ->withHeader('Content-Type', 'application/problem+json')
            ->withHeader('Cache-Control', 'no-store')
        ;
    }
}
