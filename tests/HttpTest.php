<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use DomainException;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Http\SyncSettings;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogModule;
use EugeneErg\Framework\Tests\Shop\Catalog\Names;
use EugeneErg\Framework\Tests\Shop\Catalog\NamesInDatabase;
use EugeneErg\Framework\Tests\Shop\Market\Desk;
use EugeneErg\Framework\Tests\Shop\Market\Health;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Market\Offers;
use EugeneErg\Framework\Tests\Shop\Market\OfferView;
use EugeneErg\Framework\Tests\Shop\Market\OnlyAnna;
use EugeneErg\Framework\Tests\Shop\Market\RoomRoutes;
use EugeneErg\Framework\Tests\Shop\Market\Shelf;
use EugeneErg\Framework\Tests\Shop\Shared\Clock;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Shop\Shared\Users;
use EugeneErg\Framework\WrongApplication;
use EugeneErg\Router\Access;
use EugeneErg\Router\Decision;
use EugeneErg\Router\ForEveryone;
use EugeneErg\Router\Refusals;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Limits;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use stdClass;
use Stringable;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class HttpTest extends TestCase
{
    private const array ENVIRONMENT = ['SYNC_SECRET' => '0123456789abcdef'];
    private const string OFFERS = '{"reads":{"all":{"name":"offers","select":{"owner":true}}}}';

    /** @param array<string, string> $headers */
    #[DataProvider('provideARequestIsAnsweredCases')]
    public function testARequestIsAnswered(int $status, string $body, string $method, string $path, array $headers = []): void
    {
        $answer = self::app(self::market())->http(new Environment(self::ENVIRONMENT))->handle(new ServerRequest($method, $path, $headers));

        self::assertSame([$status, $body], [$answer->getStatusCode(), (string) $answer->getBody()]);
    }

    /** @return iterable<array{0: int, 1: string, 2: string, 3: string, 4?: array<string, string>}> */
    public static function provideARequestIsAnsweredCases(): iterable
    {
        yield [200, Offers::class . ' disk', 'GET', '/health/disk'];

        yield [200, Offers::class . ' ', 'GET', '/closed', ['User' => 'anna']];

        yield [403, '{"title":"Forbidden","status":403,"type":"about:blank"}', 'GET', '/closed'];

        yield [404, '{"title":"Not Found","status":404,"type":"about:blank"}', 'GET', '/nothing'];

        yield [405, '{"title":"Method Not Allowed","status":405,"type":"about:blank"}', 'POST', '/health/disk'];

        yield [404, '{"title":"Not Found","status":404,"type":"about:blank"}', 'POST', '/synchro'];
    }

    public function testOneProcessAnswersMany(): void
    {
        $entry = self::app(self::market())->http(new Environment(self::ENVIRONMENT));

        foreach (['anna', 'boris', '', 'anna'] as $user) {
            $answer = $entry->handle(self::read($user));
            self::assertSame(200, $answer->getStatusCode(), (string) $answer->getBody());
            self::assertStringContainsString('"owner":"' . ($user === '' ? 'guest' : $user) . '"', (string) $answer->getBody());
            self::assertSame(404, $entry->handle(new ServerRequest('GET', '/nothing'))->getStatusCode());
        }
    }

    public function testWithoutSyncItsPathsAreOfRoutes(): void
    {
        $app = self::app(new MarketModule(static fn(Definition $module) => $module->route('POST', '/sync/read', OnlyAnna::class, new ForEveryone()))); // @phpstan-ignore argument.type
        self::assertCount(1, $app->check()->problems, 'no secret is asked for');
        self::assertSame(404, self::app(new MarketModule())->http(new Environment([]))->handle(self::read('anna'))->getStatusCode());
    }

    public function testWhatAnApplicationMaySay(): void
    {
        $refusals = new class implements Refusals {
            #[Override]
            public function notFound(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(404, [], 'ours');
            }

            #[Override]
            public function methodNotAllowed(ServerRequestInterface $request, array $methods): ResponseInterface
            {
                return new Response(405);
            }

            #[Override]
            public function unauthenticated(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(401);
            }

            #[Override]
            public function forbidden(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(403);
            }
        };
        $entry = self::app(self::market(static function (Definition $module) use ($refusals): void {
            $module->bind(Refusals::class, $refusals);
            $module->bind(Limits::class, new Limits(body: 5));
        }))->http(new Environment(self::ENVIRONMENT));

        self::assertSame('ours', (string) $entry->handle(new ServerRequest('GET', '/nothing'))->getBody());
        self::assertSame(413, $entry->handle(self::read('anna'))->getStatusCode());
    }

    public function testTheHydratorAndTheLogOfTheApplication(): void
    {
        $hydrator = new class implements Hydrator {
            #[Override]
            public function hydrate(string $class, array $data): object
            {
                return new $class('by ours');
            }
        };
        $log = new class extends AbstractLogger {
            /** @var list<mixed> */
            public array $exceptions = [];

            /** @param array<mixed> $context */
            #[Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->exceptions[] = $context['exception'] ?? null;
            }
        };
        $entry = self::app(self::market(), static function (Definition $module) use ($hydrator, $log): void { // sync of two modules is one
            $module->sync(BrokenShelf::class);
            $module->bind(Hydrator::class, $hydrator);
            $module->bind(LoggerInterface::class, $log);
        })->http(new Environment(self::ENVIRONMENT));
        $answer = (string) $entry->handle(self::read('anna', '{"reads":{"broken":{"name":"broken","args":{"text":"x"},"select":{"owner":true}},"all":{"name":"offers","select":{"owner":true}}}}'))->getBody();

        self::assertStringContainsString('"owner":"anna"', $answer);
        self::assertInstanceOf(DomainException::class, $log->exceptions[0] ?? null);
        self::assertSame('by ours', $log->exceptions[0]->getMessage());
    }

    #[DataProvider('provideItDoesNotStartCases')]
    public function testItDoesNotStart(string $expected, MarketModule $market, string $secret = '0123456789abcdef'): void
    {
        try {
            self::app($market)->http(new Environment(['SYNC_SECRET' => $secret]));
            self::fail('It has started.');
        } catch (WrongApplication $exception) {
            self::assertSame([$expected], self::texts($exception->problems));
        }
    }

    /** @return iterable<string, array{0: string, 1: MarketModule, 2?: string}> */
    public static function provideItDoesNotStartCases(): iterable
    {
        yield 'no secret' => ['SyncSettings: SYNC_SECRET must exist', self::market(), ''];

        yield 'short secret' => ['SyncSettings: SYNC_SECRET must be at least 16 bytes long: it hides the names of the topics.', self::market(), '0123456789abcde'];

        yield 'wrong group' => ['MarketModule: RoomRoutes: GET room: a path begins with a slash.', self::market(static fn(Definition $module) => $module->routes(new ForEveryone(), new RoomRoutes('room')))];

        yield 'wrong route' => ['MarketModule: GET health: a path begins with a slash.', self::market(static fn(Definition $module) => $module->route('GET', 'health', Health::class, new ForEveryone()))];
    }

    public function testTheSecretIsCheckedWithAnEnvironment(): void
    {
        $app = self::app(self::market());
        self::assertSame([], self::texts($app->check()->problems));
        self::assertSame([], self::texts($app->check(new Environment(self::ENVIRONMENT))->problems));
        self::assertCount(1, $app->check(new Environment(['SYNC_SECRET' => 'short']))->problems);
        self::assertSame('0123456789abcdef', $app->start(new Environment(self::ENVIRONMENT))->get(SyncSettings::class)->secret->reveal());
    }

    public function testAModuleMayMakeTheSecretItself(): void
    {
        $app = self::app(self::market(static fn(Definition $module) => $module->settings(SyncSettings::class)));
        self::assertSame([], self::texts($app->check()->problems));
        self::assertSame(200, $app->http(new Environment(self::ENVIRONMENT))->handle(self::read('anna'))->getStatusCode());
    }

    /** @param list<string> $expected */
    #[DataProvider('provideAMistakeOfTheDeveloperIsToldCases')]
    public function testAMistakeOfTheDeveloperIsTold(array $expected, App $app): void
    {
        self::assertSame($expected, self::texts($app->check()->problems));
    }

    /** @return iterable<string, array{list<string>, App}> */
    public static function provideAMistakeOfTheDeveloperIsToldCases(): iterable
    {
        $missing = 'It cannot be built: say which class stands for it.';

        yield 'nobody answers' => [["ResponseFactoryInterface: {$missing}", "StreamFactoryInterface: {$missing}"], new App(new MarketModule(static fn(Definition $module) => $module->route('GET', '/', OnlyRoot::class, new ForEveryone())))];

        yield 'nobody tells who asks' => [
            ["Accounts: {$missing}", "ResponseFactoryInterface: {$missing}", "StreamFactoryInterface: {$missing}", "UnitOfWork: {$missing}", "Journal: {$missing}"],
            new App(self::catalog(), new SharedModule(static fn(Definition $module) => $module->share(Clock::class)), new MarketModule(static function (Definition $module): void {
                $module->uses(CatalogModule::class);
                $module->sync(Shelf::class, Desk::class);
            })),
        ];

        yield 'commands without a journal' => [["UnitOfWork: {$missing}", "Journal: {$missing}"], self::app(self::market(static fn(Definition $module) => $module->sync(Desk::class)))];

        yield 'no handler and no access' => [
            ['Routes: GET /a: stdClass is no RequestHandlerInterface.', 'Routes: GET /b: stdClass is no Access.'],
            self::app(self::market(static function (Definition $module): void {
                $module->route('GET', '/a', stdClass::class, new ForEveryone()); // @phpstan-ignore argument.type
                $module->route('GET', '/b', Health::class, stdClass::class); // @phpstan-ignore argument.type
            })),
        ];

        yield 'two routes for the same' => [
            ['MarketModule: GET /health/{other} of OnlyRoot and /health/{part} of Health are for the same requests.'],
            self::app(self::market(static fn(Definition $module) => $module->route('GET', '/health/{other}', OnlyRoot::class, new ForEveryone()))),
        ];

        yield 'under sync' => [
            ['MarketModule: GET /sync/state is never opened: all under /sync/ is of sync.'],
            self::app(self::market(static fn(Definition $module) => $module->route('GET', '/sync/state', Health::class, new ForEveryone()))),
        ];

        yield 'of another module' => [
            [
                'CatalogModule: It gives sync Shelf, which MarketModule does not share.',
                'CatalogModule: Its GET /ours is answered by Health, which MarketModule does not share.',
                'CatalogModule: Its GET /ours is open by OnlyAnna, which MarketModule does not share.',
            ],
            self::app(self::market(), static function (Definition $module): void {
                $module->sync(Shelf::class);
                $module->route('GET', '/ours', Health::class, OnlyAnna::class);
            }),
        ];

        yield 'nothing to give' => [
            ['OnlyAnna: It is given to sync, but has no public method with #[Read], #[Lookup], #[ListOf] or #[Command].'],
            self::app(self::market(static fn(Definition $module) => $module->sync(OnlyAnna::class))),
        ];

        yield 'two for one name' => [
            ["Sync: AnotherShelf::offers(): the read 'offers' is already given by Shelf::offers()."],
            self::app(self::market(static fn(Definition $module) => $module->sync(AnotherShelf::class))),
        ];

        yield 'no such class' => [
            ['Nothing: There is no such class.'],
            self::app(self::market(static fn(Definition $module) => $module->sync('App\Nothing'))), // @phpstan-ignore argument.type
        ];

        yield 'a handler that needs what is not there' => [
            ["Refusals: {$missing} (needed by NeedsRefusals, as refusals)"],
            self::app(self::market(), static fn(Definition $module) => $module->route('GET', '/needs', NeedsRefusals::class, new ForEveryone())),
        ];

        yield 'an access that needs what is not there' => [
            ["Refusals: {$missing} (needed by AccessNeedsRefusals, as refusals)"],
            self::app(self::market(static fn(Definition $module) => $module->route('GET', '/needs', Health::class, AccessNeedsRefusals::class))),
        ];
    }

    /** @param null|Closure(Definition): void $catalog */
    private static function app(MarketModule $market, ?Closure $catalog = null): App
    {
        return new App(new SharedModule(static function (Definition $module): void {
            $module->bind(Accounts::class, Users::class);
            $module->bind(ResponseFactoryInterface::class, Psr17Factory::class);
            $module->bind(StreamFactoryInterface::class, Psr17Factory::class);
            $module->bind(Psr17Factory::class, new Psr17Factory());
            $module->share(Clock::class);
        }), self::catalog($catalog), $market);
    }

    /** @param null|Closure(Definition): void $more */
    private static function catalog(?Closure $more = null): CatalogModule
    {
        return new CatalogModule(static function (Definition $module) use ($more): void {
            $module->uses(SharedModule::class);
            $module->bind(Names::class, NamesInDatabase::class);
            $module->share(Names::class);

            if ($more !== null) {
                $more($module);
            }
        });
    }

    /** @param null|Closure(Definition): void $more */
    private static function market(?Closure $more = null): MarketModule
    {
        return new MarketModule(static function (Definition $module) use ($more): void {
            $module->uses(CatalogModule::class);
            $module->sync(Shelf::class);
            $module->route('GET', '/health/{part}', Health::class, new ForEveryone());
            $module->route('GET', '/closed', Health::class, OnlyAnna::class);

            if ($more !== null) {
                $more($module);
            }
        });
    }

    private static function read(string $user, string $body = self::OFFERS): ServerRequest
    {
        return new ServerRequest('POST', '/sync/read', ['Sync-Protocol' => '1', 'User' => $user], $body);
    }

    /**
     * @param list<Problem> $problems
     *
     * @return list<string>
     */
    private static function texts(array $problems): array
    {
        return array_map(static fn(Problem $problem): string => (string) preg_replace('/(?:\w+\\\)+(\w+)/', '$1', $problem->text()), $problems);
    }
}

final readonly class AnotherShelf
{
    /** @return list<OfferView> */
    #[Read('offers', OfferView::class)]
    public function offers(): array
    {
        return [];
    }
}
final readonly class Question
{
    public function __construct(public string $text) {}
}
final readonly class BrokenShelf
{
    /** @return list<OfferView> */
    #[Read('broken', OfferView::class)]
    public function broken(Question $question): array
    {
        throw new DomainException($question->text);
    }
}
final readonly class AccessNeedsRefusals implements Access
{
    public function __construct(private Refusals $refusals) {}

    #[Override]
    public function decide(ServerRequestInterface $request): Decision
    {
        return $this->refusals->forbidden($request)->getStatusCode() === 403 ? Decision::Forbidden : Decision::Allowed;
    }
}
final readonly class OnlyRoot implements RequestHandlerInterface
{
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response();
    }
}
final readonly class NeedsRefusals implements RequestHandlerInterface
{
    public function __construct(private Refusals $refusals) {}

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->refusals->notFound($request);
    }
}
