<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\AssertHttp\Psr\RequestReader;
use EugeneErg\AssertHttp\UnreadableInput;
use EugeneErg\Router\Matched;
use Psr\Http\Message\ServerRequestInterface;

/**
 * A request as an object: its class says by attributes of assert-http where every field is, and by those of Assert what
 * it may be.
 *
 *     $input = $this->requests->read($request, ShowOrders::class);
 */
final readonly class Requests
{
    public function __construct(private RequestReader $reader) {}

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     *
     * @throws InvalidRequest which need not be caught: it is answered with 422 and the fields, or with 400
     */
    public function read(ServerRequestInterface $request, string $class): object
    {
        try {
            // @phpstan-ignore missingType.checkedException (the exception of the closure takes its place)
            return $this->reader
                ->read($request, Matched::of($request)->parameters)
                ->hydrate($class, static fn(array $violations, Problem $problem): InvalidRequest => new InvalidRequest($problem))
            ;
        } catch (UnreadableInput $exception) {
            throw new InvalidRequest(Problem::unreadable($exception->getMessage()));
        }
    }
}
