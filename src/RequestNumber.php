<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use Psr\Http\Message\ServerRequestInterface;

/**
 * The number of the request that is being answered: it is in the header X-Request-Id of the answer and in the lines of
 * the log, so one finds the other. One request is answered at a time.
 */
final class RequestNumber
{
    private ?string $current = null;

    /** Null when no request is answered: in the console. */
    public function current(): ?string
    {
        return $this->current;
    }

    /**
     * The number that the web server has given, or a new one. A client may send any, so only a plain one is taken.
     *
     * @internal
     */
    public function begin(ServerRequestInterface $request): string
    {
        $given = $request->getHeaderLine('X-Request-Id');

        return $this->current = preg_match('/^[\w-]{16,64}$/', $given) === 1 ? $given : bin2hex(random_bytes(16)); // @phpstan-ignore missingType.checkedException (PHP has no randomness then, and nothing works)
    }

    /** @internal */
    public function end(): void
    {
        $this->current = null;
    }
}
