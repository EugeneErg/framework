<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use DateTimeImmutable;
use EugeneErg\AssertContainer\Container;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\SignIn\Having;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogModule;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Market\OfferView;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Shop\Shared\Users;
use EugeneErg\Router\Access;
use EugeneErg\Router\Caller;
use EugeneErg\Router\Decision;
use EugeneErg\Sessions\Session;
use EugeneErg\Sync\Account;
use EugeneErg\Sync\Attributes\Needs;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Right;
use LogicException;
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
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use stdClass;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class RightsTest extends TestCase
{
    /** @param class-string<Access> $by */
    #[DataProvider('provideARouteAsksForTheRightCases')]
    public function testARouteAsksForTheRight(string $by, string $user, int $status, string $told = ''): void
    {
        $app = self::app(static fn(Definition $module) => $module->route('GET', '/reports', Reports::class, new Having(Moderator::class, $by)));
        self::assertSame([], $app->check(self::environment())->problems);
        $answer = $app->http(self::environment())->handle(new ServerRequest('GET', '/reports', ['User' => $user]));

        self::assertSame($status, $answer->getStatusCode());
        self::assertSame($told, $answer->getHeaderLine('Who'));
    }

    /** @return iterable<string, array{0: class-string<Access>, 1: string, 2: int, 3?: string}> */
    public static function provideARouteAsksForTheRightCases(): iterable
    {
        yield 'by a session' => [BySession::class, 'anna', 200, Session::class];

        yield 'by a session, without the right' => [BySession::class, 'boris', 403];

        yield 'by a session, nobody' => [BySession::class, '', 401];

        yield 'by an account' => [ByAccount::class, 'anna', 200, Account::class];

        yield 'by an account, without the right' => [ByAccount::class, 'boris', 403];

        yield 'open to a guest, but he has no rights' => [ByAccount::class, '', 401];

        yield 'refused before the right is asked for' => [ByAccount::class, 'closed', 403];

        yield 'he is known by what is no user' => [ByObject::class, 'anna', 500];
    }

    public function testSyncAsksForTheSameRight(): void
    {
        $app = self::app(static fn(Definition $module) => $module->sync(SecretShelf::class));
        self::assertSame([], $app->check(self::environment())->problems);
        $read = static fn(string $user): string => (string) $app->http(self::environment())->handle(new ServerRequest('POST', '/sync/read', ['Sync-Protocol' => '1', 'User' => $user], '{"reads":{"all":{"name":"secrets","select":{}}}}'))->getBody();

        self::assertStringContainsString('"kind":"full"', $read('anna'));
        self::assertStringContainsString('"code":"denied"', $read('boris'));
        self::assertStringContainsString('"code":"denied"', $read(''));
    }

    /**
     * @param list<string>                   $problems
     * @param Closure(Definition): void      $market
     * @param null|Closure(Definition): void $catalog
     */
    #[DataProvider('provideMistakesAreToldByTheCheckCases')]
    public function testMistakesAreToldByTheCheck(array $problems, Closure $market, ?Closure $catalog = null): void
    {
        self::assertSame($problems, array_map(
            static fn(Problem $problem): string => (string) preg_replace('/(?:\w+\\\)+(\w+)/', '$1', $problem->text()),
            self::app($market, $catalog)->check(self::environment())->problems,
        ));
    }

    /** @return iterable<string, array{0: list<string>, 1: Closure(Definition): void, 2?: Closure(Definition): void}> */
    public static function provideMistakesAreToldByTheCheckCases(): iterable
    {
        $missing = 'It cannot be built: say which class stands for it.';

        yield 'a right that cannot be made, for a route' => [
            ["Staff: {$missing} (needed by NeedsStaff, as staff)"],
            static fn(Definition $module) => $module->route('GET', '/reports', Reports::class, new Having(NeedsStaff::class, BySession::class)),
        ];

        yield 'a right that cannot be made, for sync' => [
            ["Staff: {$missing} (needed by NeedsStaff, as staff)"],
            static fn(Definition $module) => $module->sync(StaffShelf::class),
        ];

        yield 'an access that cannot be made' => [
            ["Staff: {$missing} (needed by StaffAccess, as staff)"],
            static fn(Definition $module) => $module->route('GET', '/reports', Reports::class, new Having(Moderator::class, StaffAccess::class)),
        ];

        yield 'no right and no access' => [
            ['Routes: GET /reports: Reports is no Right.', 'Routes: GET /reports: Reports is no Access.'],
            static fn(Definition $module) => $module->route('GET', '/reports', Reports::class, new Having(Reports::class, Reports::class)), // @phpstan-ignore argument.type, argument.type
        ];

        yield 'a right of another module' => [
            ['MarketModule: It shares Reports, which is not its own.', 'MarketModule: Its SecretShelf::secrets() needs Moderator, which CatalogModule does not share.', 'MarketModule: Its GET /reports is open by Moderator, which CatalogModule does not share.'],
            static function (Definition $module): void {
                $module->share(Reports::class); // what is told before stays
                $module->sync(SecretShelf::class);
                $module->route('GET', '/reports', Reports::class, new Having(Moderator::class, BySession::class));
            },
            static fn(Definition $module) => $module->bind(Moderator::class, []),
        ];
    }

    public function testItIsNotAskedByItself(): void
    {
        $this->expectExceptionObject(new LogicException('The access is given to a route of a module, and is not asked by itself.'));
        (new Having(Moderator::class))->decide(new ServerRequest('GET', '/'));
    }

    public function testWhoIsNoUserHasNoRights(): void
    {
        $this->expectExceptionObject(new LogicException(ByObject::class . ' must tell who asks by a Session or an Account to have his rights asked for, stdClass given.'));
        (new Having(Moderator::class, ByObject::class))->with(new Container([]))->decide(new ServerRequest('GET', '/'));
    }

    /**
     * @param Closure(Definition): void      $market
     * @param null|Closure(Definition): void $catalog
     */
    private static function app(Closure $market, ?Closure $catalog = null): App
    {
        return new App(new SharedModule(static function (Definition $module): void {
            $module->bind(Accounts::class, Users::class);
            $module->bind(ResponseFactoryInterface::class, Psr17Factory::class);
            $module->bind(StreamFactoryInterface::class, Psr17Factory::class);
            $module->bind(LoggerInterface::class, NullLogger::class);
            $module->share(Accounts::class, ResponseFactoryInterface::class, StreamFactoryInterface::class, LoggerInterface::class);
        }), new CatalogModule($catalog), new MarketModule($market));
    }

    private static function environment(): Environment
    {
        return new Environment(['SYNC_SECRET' => '0123456789abcdef']);
    }
}

final readonly class Moderator implements Right
{
    #[Override]
    public function has(Account $account): bool
    {
        return $account->id === 'anna';
    }
}

interface Staff {}

final readonly class NeedsStaff implements Right
{
    public function __construct(public Staff $staff) {}

    #[Override]
    public function has(Account $account): bool
    {
        return true;
    }
}

final readonly class SecretShelf
{
    /** @return list<OfferView> */
    #[Read('secrets', OfferView::class), Needs(Moderator::class)]
    public function secrets(): array
    {
        return [];
    }
}

final readonly class StaffShelf
{
    /** @return list<OfferView> */
    #[Read('secrets', OfferView::class), Needs(NeedsStaff::class)]
    public function secrets(): array
    {
        return [];
    }
}

final readonly class Reports implements RequestHandlerInterface
{
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $caller = $request->getAttribute(Caller::class);

        return new Response(headers: ['Who' => $caller instanceof Caller ? $caller->who::class : '']);
    }
}

final readonly class BySession implements Access
{
    #[Override]
    public function decide(ServerRequestInterface $request): Caller|Decision
    {
        $user = $request->getHeaderLine('User');
        $now = new DateTimeImmutable();

        return $user === '' ? Decision::Unauthenticated : new Caller(new Session('1', $user, null, $now, $now, $now));
    }
}

final readonly class ByAccount implements Access
{
    #[Override]
    public function decide(ServerRequestInterface $request): Caller|Decision
    {
        $user = $request->getHeaderLine('User');

        return match ($user) {
            '' => Decision::Allowed,
            'closed' => Decision::Forbidden,
            default => new Caller(new Account($user)),
        };
    }
}

final readonly class StaffAccess implements Access
{
    public function __construct(public Staff $staff) {}

    #[Override]
    public function decide(ServerRequestInterface $request): Decision
    {
        return Decision::Allowed;
    }
}

final readonly class ByObject implements Access
{
    #[Override]
    public function decide(ServerRequestInterface $request): Caller
    {
        return new Caller(new stdClass());
    }
}
