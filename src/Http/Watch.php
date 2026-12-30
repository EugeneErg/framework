<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertContainer\Container;
use EugeneErg\Framework\RequestNumber;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Gives every request a number, and tells the log which of them took long.
 *
 * @internal
 */
final readonly class Watch implements RequestHandlerInterface
{
    /** So many bytes of the names of sync are told. */
    private const int NAMES = 200;

    public function __construct(private RequestHandlerInterface $handler, private Container $services) {}

    /** @throws ContainerExceptionInterface when the services were not checked */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $number = $this->services->get(RequestNumber::class);
        $id = $number->begin($request);
        $begun = hrtime(true);

        try {
            $answer = $this->handler->handle($request);
            $seconds = (hrtime(true) - $begun) / 1e9;

            // @infection-ignore-all nobody waits exactly so long
            if ($seconds > $this->services->get(SlowRequests::class)->after) {
                $this->services->get(LoggerInterface::class)->warning(\sprintf('slow: %s took %.2f s', self::name($request, $answer), $seconds));
            }

            return $answer->withHeader('X-Request-Id', $id);
        } finally {
            $number->end();
        }
    }

    /** Without the query: it may hold what the log must not. */
    private static function name(ServerRequestInterface $request, ResponseInterface $answer): string
    {
        $path = $request->getUri()->getPath();
        $name = "{$request->getMethod()} {$path}";

        // a body that sync has refused may be of any size
        if (!str_starts_with($path, Entry::SYNC) || $answer->getStatusCode() !== 200) {
            return $name;
        }

        $body = json_decode((string) $request->getBody(), true);
        $names = [];

        foreach (['reads', 'commands'] as $kind) {
            foreach (\is_array($body) && \is_array($body[$kind] ?? null) ? $body[$kind] : [] as $asked) {
                if (\is_array($asked) && \is_string($asked['name'] ?? null)) {
                    $names[$asked['name']] = $asked['name'];
                }
            }
        }

        return "{$name} (" . substr((string) preg_replace('/[^\w.:, -]/', '?', implode(', ', $names)), 0, self::NAMES) . ')';
    }
}
