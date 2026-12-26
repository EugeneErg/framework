<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertContainer\Container;
use EugeneErg\AssertHttp\Failures;
use EugeneErg\AssertHttp\Problems\Failure;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\Framework\SignIn\Having;
use EugeneErg\Router\Refusals;
use EugeneErg\Router\Route;
use EugeneErg\Router\Router;
use EugeneErg\Router\Routes;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Files;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\Marks;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Signals;
use EugeneErg\Sync\Sync;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Where a request comes in: to sync or to a route. Each of them is made when the first request for it comes.
 *
 * @internal
 */
final class Entry implements RequestHandlerInterface
{
    /** The paths of sync are under it. */
    public const string SYNC = '/sync/';

    private ?Sync $sync = null;
    private ?Router $router = null;

    /** @param list<class-string> $syncs */
    public function __construct(private readonly Container $services, private readonly Routes $routes, private readonly array $syncs) {}

    /** @throws ContainerExceptionInterface when the services were not checked */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $isSync = $this->syncs !== [] && str_starts_with($request->getUri()->getPath(), self::SYNC);

        try {
            // @infection-ignore-all to make them for every request is the same, only slower
            return $isSync ? ($this->sync ??= $this->sync())->handle($request) : ($this->router ??= $this->router())->handle($request);
        } catch (Throwable $exception) {
            return $this->problems()->write($this->problem($exception), $request);
        }
    }

    /** What the client did wrong is told to it; of any other failure it learns nothing, and the log everything. */
    private function problem(Throwable $exception): Problem
    {
        if ($exception instanceof Failure) {
            return $exception->problem();
        }

        $this->services->get(LoggerInterface::class)->error($exception->getMessage(), ['exception' => $exception]);

        return new Problem(Failures::title(500), 500);
    }

    private function problems(): ProblemWriter
    {
        return $this->given(ProblemWriter::class) ?? new StandardProblems($this->services->get(ResponseFactoryInterface::class), $this->services->get(StreamFactoryInterface::class));
    }

    private function sync(): Sync
    {
        return new Sync(
            Compiler::compile($this->syncs), // @phpstan-ignore missingType.checkedException (a class that is not there is told by the check)
            accounts: $this->services->get(Accounts::class),
            instances: new ServiceInstances($this->services),
            responses: $this->services->get(ResponseFactoryInterface::class),
            streams: $this->services->get(StreamFactoryInterface::class),
            secret: $this->services->get(SyncSettings::class)->secret->reveal(),
            hydrator: $this->given(Hydrator::class) ?? new SimpleHydrator(),
            work: $this->given(UnitOfWork::class),
            marks: $this->given(Marks::class),
            journal: $this->given(Journal::class),
            signals: $this->services->get(Signals::class),
            logger: $this->services->get(LoggerInterface::class),
            limits: $this->given(Limits::class) ?? new Limits(),
            files: $this->given(Files::class),
        );
    }

    private function router(): Router
    {
        $routes = array_map(fn(Route $route): Route => $route->access instanceof Having
            ? new Route($route->method, $route->path, $route->handler, $route->access->with($this->services))
            : $route, $this->routes->all);

        return new Router(new Routes(...$routes), $this->services, $this->given(Refusals::class) ?? new ProblemRefusals($this->problems()));
    }

    /**
     * What an application may do without.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return null|T
     */
    private function given(string $class): ?object
    {
        return $this->services->has($class) ? $this->services->get($class) : null;
    }
}
