<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Http;

use EugeneErg\AssertContainer\Container;
use EugeneErg\Router\BareRefusals;
use EugeneErg\Router\Refusals;
use EugeneErg\Router\Router;
use EugeneErg\Router\Routes;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\Marks;
use EugeneErg\Sync\Contracts\SignalSender;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\Sync\Sync;
use Override;
use Psr\Container\ContainerExceptionInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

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

        // @infection-ignore-all to make them for every request is the same, only slower
        return $isSync ? ($this->sync ??= $this->sync())->handle($request) : ($this->router ??= $this->router())->handle($request);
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
            signals: $this->given(SignalSender::class),
            logger: $this->given(LoggerInterface::class) ?? new NullLogger(),
            limits: $this->given(Limits::class) ?? new Limits(),
        );
    }

    private function router(): Router
    {
        return new Router($this->routes, $this->services, $this->given(Refusals::class) ?? new BareRefusals($this->services->get(ResponseFactoryInterface::class)));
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
