<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use EugeneErg\Sessions\Lifetime;
use EugeneErg\Sessions\SessionCookie;
use EugeneErg\Sessions\SessionRepository;
use EugeneErg\Framework\SignIn\DatabaseSessions;
use EugeneErg\Framework\SignIn\SignedIn;
use EugeneErg\Framework\SignIn\SignedInByCookie;
use EugeneErg\Framework\Tests\Shop\Market\RoomRoutes;
use EugeneErg\Sessions\TokenSource;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogModule;
use EugeneErg\Framework\Tests\Shop\Catalog\Names;
use EugeneErg\Framework\Tests\Shop\Catalog\NamesInDatabase;
use EugeneErg\Framework\Tests\Shop\Market\Door;
use EugeneErg\Framework\Tests\Shop\Market\Shelf;
use EugeneErg\Framework\Tests\Shop\Shared\Clock;
use EugeneErg\Router\ForEveryone;
use Psr\Http\Server\RequestHandlerInterface;
use ArrayObject;
use Override;
use SensitiveParameter;
use EugeneErg\Auths\Otp\CodeSenderInterface;
use EugeneErg\Auths\Otp\Otp;
use EugeneErg\Auths\Otp\ChallengeRepositoryInterface;
use EugeneErg\Auths\Identity\Identities;
use EugeneErg\Auths\Identity\AttachResult;
use EugeneErg\Auths\Identity\IdentityRepositoryInterface;
use EugeneErg\Auths\OAuth\AuthorizationRepositoryInterface;
use EugeneErg\Auths\Inbound\InboundRequestRepositoryInterface;
use EugeneErg\Auths\Password\AttemptRepositoryInterface;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Framework\SignIn\SignInModule;
use EugeneErg\Framework\SignIn\DatabaseChallenges;
use EugeneErg\Framework\SignIn\DatabaseIdentities;
use EugeneErg\Framework\SignIn\DatabaseAuthorizations;
use EugeneErg\Framework\SignIn\DatabaseInboundRequests;
use EugeneErg\Framework\SignIn\DatabaseAttempts;
use DateTimeImmutable;
use EugeneErg\AssertConsole\MemoryOutput;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Database\DatabaseModule;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Sync\DatabaseMarks;
use EugeneErg\Framework\Sync\SyncModule;
use EugeneErg\Framework\SystemClock;
use EugeneErg\Framework\Tests\Shop\Market\Desk;
use EugeneErg\Framework\Tests\Shop\Market\Letter;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Shop\Shared\Users;
use EugeneErg\Framework\Tests\Shop\Shared\Watch;
use EugeneErg\Framework\Tests\Sync\Database as SyncDatabase;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Preparer\Sql;
use EugeneErg\Preparer\Source\Rows;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\PreparerPdo\RowMapper;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Marks;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class ReadyModulesTest extends TestCase
{
    #[DataProvider('provideSyncKeepsItsCommandsInTheDatabaseCases')]
    public function testSyncKeepsItsCommandsInTheDatabase(Driver $driver): void
    {
        $database = new SyncDatabase($driver);
        $database->clear();
        $app = self::app();
        $environment = self::environment($driver);

        self::assertSame([], $app->check($environment)->problems);
        self::assertSame(['sync:tables', 'Done.'], self::told($app, $environment, 'migrate'));

        $entry = $app->http($environment);
        $body = '{"client":"phone_________________________","commands":[{"seq":1,"name":"close","args":{}}]}';
        $answers = [];

        for ($time = 0; $time < 2; ++$time) {
            $answer = $entry->handle(new ServerRequest('POST', '/sync/commands', ['Sync-Protocol' => '1', 'User' => 'anna'], $body));
            $answers[] = (string) $answer->getBody();
            self::assertSame(200, $answer->getStatusCode(), (string) $answer->getBody());
        }

        self::assertCount(1, array_unique($answers));
        self::assertInstanceOf(DatabaseMarks::class, $app->start($environment)->get(Marks::class));
        self::assertSame(['anna'], $database->values('SELECT account FROM sync_commands'));
    }

    /** @return iterable<string, array{Driver}> */
    public static function provideSyncKeepsItsCommandsInTheDatabaseCases(): iterable
    {
        yield 'PostgreSQL' => [Driver::PostgreSql];

        yield 'MySQL' => [Driver::MySql];
    }

    public function testWhatIsOutOfDateIsForgotten(): void
    {
        $database = new SyncDatabase(Driver::PostgreSql);
        $database->clear();
        $app = self::app();
        $environment = self::environment(Driver::PostgreSql);
        self::told($app, $environment, 'migrate');
        // the clock of the test is at 2026-01-02 03:04:05
        $database->pdo->exec("INSERT INTO sync_commands VALUES ('anna', 'phone', 1, NULL, NULL, '2025-12-03 03:04:04+00'), ('anna', 'phone', 2, NULL, NULL, '2025-12-03 03:04:05+00'), ('anna', 'phone', 3, NULL, NULL, '2026-01-01 03:04:04+00')");
        $database->pdo->exec("INSERT INTO sync_marks VALUES ('a', '', '', '', '{}', '2026-01-02 03:04:05+00'), ('b', '', '', '', '{}', '2026-01-02 03:04:06+00')");

        self::assertSame(['Commands and ids: 1, marks: 1.'], self::told($app, $environment, 'sync:forget'));
        self::assertSame(['Commands and ids: 2, marks: 0.'], self::told($app, $environment, 'sync:forget', '--days=1'));
        self::assertSame(['--days must be greater than or equal to 1'], self::told($app, $environment, 'sync:forget', '--days=0'));
    }

    #[DataProvider('provideSyncKeepsItsCommandsInTheDatabaseCases')]
    public function testAModuleSignsInByACode(Driver $driver): void
    {
        $database = new SyncDatabase($driver);
        $database->clear();
        $sent = new ArrayObject();
        $sender = new readonly class ($sent) implements CodeSenderInterface {
            /** @param ArrayObject<int, string> $sent */
            public function __construct(private ArrayObject $sent) {}

            #[Override]
            public function send(ChannelAddress $address, #[SensitiveParameter] string $code, Action $action, DateTimeImmutable $expiresAt): void
            {
                $this->sent->append($code);
            }
        };
        $app = new App(new DatabaseModule(), new SignInModule(), new MarketModule(static function (Definition $module) use ($sender): void {
            $module->bind(Otp::class, static fn(ChallengeRepositoryInterface $challenges, ClockInterface $clock): Otp => new Otp(new ProviderType('email'), $sender, $challenges, $clock, str_repeat('s', 32)));
            $module->share(Otp::class);
        }));
        $environment = self::environment($driver);
        self::assertSame([], $app->check($environment)->problems);
        self::assertSame(['sign-in:tables', 'sign-in:sessions', 'Done.'], self::told($app, $environment, 'migrate'));

        $services = $app->start($environment);
        $otp = $services->get(Otp::class);
        $identities = $services->get(Identities::class);
        $started = $otp->start(new ChannelAddress('anna@example.com'), new Action('sign-in'));
        $proof = $otp->verify($started->id, $sent[0] ?? '', new Action('sign-in'));
        self::assertNull($identities->ownerOf($proof));
        self::assertSame(AttachResult::Attached, $identities->attach(new UserId('5'), $proof));
        self::assertSame('5', $identities->ownerOf($proof)?->value);
    }

    #[DataProvider('provideSyncKeepsItsCommandsInTheDatabaseCases')]
    public function testWhoHasSignedInIsKnownToRoutesAndToSync(Driver $driver): void
    {
        $database = new SyncDatabase($driver);
        $database->clear();
        $environment = self::environment($driver);
        $app = self::doors();
        self::assertSame([], $app->check($environment)->problems);
        self::told($app, $environment, 'migrate');
        $entry = $app->http($environment);

        $token = (string) $entry->handle(new ServerRequest('POST', '/door'))->getBody();
        $bearer = ['Authorization' => "Bearer {$token}"];
        $cookies = ['__Host-session' => $token];

        // each address looks for the token in one place, and there is no other way in
        self::assertSame([200, 'anna'], self::enter($entry, '/room', $bearer));
        self::assertSame(401, self::enter($entry, '/room', cookies: $cookies)[0]);
        self::assertSame([200, 'anna'], self::enter($entry, '/page', cookies: $cookies));
        self::assertSame(401, self::enter($entry, '/page', $bearer)[0]);
        self::assertStringContainsString('"owner":"anna"', self::whoAsks($entry, $bearer));
        self::assertStringContainsString('"owner":"guest"', self::whoAsks($entry, cookies: $cookies));

        $entry->handle(new ServerRequest('DELETE', '/door'));
        self::assertSame(401, self::enter($entry, '/room', $bearer)[0]);
        self::assertSame(401, self::enter($entry, '/page', cookies: $cookies)[0]);
        self::assertStringContainsString('"owner":"guest"', self::whoAsks($entry, $bearer));
    }

    public function testSyncMayBeAskedByACookie(): void
    {
        $database = new SyncDatabase(Driver::PostgreSql);
        $database->clear();
        $environment = self::environment(Driver::PostgreSql);
        $app = self::doors(static function (Definition $module): void {
            $module->bind(TokenSource::class, SessionCookie::class);
            $module->share(TokenSource::class);
        });
        self::assertSame([], $app->check($environment)->problems);
        self::told($app, $environment, 'migrate');
        $entry = $app->http($environment);
        $token = (string) $entry->handle(new ServerRequest('POST', '/door'))->getBody();

        self::assertStringContainsString('"owner":"anna"', self::whoAsks($entry, cookies: ['__Host-session' => $token]));
        self::assertStringContainsString('"owner":"guest"', self::whoAsks($entry, ['Authorization' => "Bearer {$token}"]));
        self::assertSame([200, 'anna'], self::enter($entry, '/room', ['Authorization' => "Bearer {$token}"]), 'a route tells it by its access');
    }

    public function testAnApplicationMayTellByItselfWhoAsksAndHowLongASessionIs(): void
    {
        $app = self::doors(static function (Definition $module): void {
            $module->bind(Accounts::class, Users::class);
            $module->bind(SessionCookie::class, ['name' => 'session', 'isSecure' => false]);
            $module->bind(Lifetime::class, ['idle' => 60, 'total' => 60, 'step' => 0]);
            $module->share(SessionCookie::class, Lifetime::class);
        });
        $database = new SyncDatabase(Driver::PostgreSql);
        $database->clear();
        $environment = self::environment(Driver::PostgreSql);
        self::assertSame([], $app->check($environment)->problems);
        self::told($app, $environment, 'migrate');

        self::assertInstanceOf(Users::class, $app->start($environment)->get(Accounts::class));
        self::assertMatchesRegularExpression('/^session=\w+; Path=\/; Max-Age=60; HttpOnly; SameSite=Lax$/', $app->http($environment)->handle(new ServerRequest('POST', '/door'))->getHeaderLine('Set-Cookie'));
    }

    public function testNoStorageOfSignInsIsForgotten(): void
    {
        $services = (new App(new DatabaseModule(), new SignInModule()))->start(self::environment(Driver::PostgreSql));

        self::assertInstanceOf(DatabaseChallenges::class, $services->get(ChallengeRepositoryInterface::class));
        self::assertInstanceOf(DatabaseIdentities::class, $services->get(IdentityRepositoryInterface::class));
        self::assertInstanceOf(DatabaseAuthorizations::class, $services->get(AuthorizationRepositoryInterface::class));
        self::assertInstanceOf(DatabaseInboundRequests::class, $services->get(InboundRequestRepositoryInterface::class));
        self::assertInstanceOf(DatabaseSessions::class, $services->get(SessionRepository::class));
        self::assertInstanceOf(DatabaseAttempts::class, $services->get(AttemptRepositoryInterface::class));
    }

    public function testOldCodesAndAttemptsAreForgotten(): void
    {
        $database = new SyncDatabase(Driver::PostgreSql);
        $database->clear();
        $app = new App(new DatabaseModule(), new SignInModule(), new SharedModule(static function (Definition $module): void {
            $module->bind(ClockInterface::class, Watch::class);
            $module->share(ClockInterface::class);
        }));
        $environment = self::environment(Driver::PostgreSql);
        self::told($app, $environment, 'migrate');
        // the clock of the test is at 2026-01-02 03:04:05
        [$old, $kept, $over, $alive] = ['2025-12-31 03:04:04+00', '2025-12-31 03:04:05+00', '2026-01-02 03:04:04+00', '2026-01-02 03:04:05+00'];

        foreach ([$old, $kept] as $time) {
            $database->pdo->exec("INSERT INTO auth_challenges VALUES ('{$time}', 'email', 'a', 'a', NULL, 'h', 0, false, '{$time}', '{$time}')");
            $database->pdo->exec("INSERT INTO auth_attempts (login_hash, created_at) VALUES ('h', '{$time}')");
            $database->pdo->exec("INSERT INTO auth_limits VALUES ('{$time}', '{$time}')");
        }

        foreach ([$over, $alive] as $time) {
            $database->pdo->exec("INSERT INTO auth_authorizations VALUES ('{$time}', 'b', 'google', 'a', NULL, 'u', '{$time}', '{$time}')");
            $database->pdo->exec("INSERT INTO auth_requests VALUES ('{$time}', '{$time}', 'telegram', 'a', NULL, NULL, NULL, '{$time}', '{$time}')");
            $database->pdo->exec("INSERT INTO auth_sessions VALUES ('{$time}', 'anna', NULL, '{$time}', '{$time}', '{$time}')");
        }

        self::assertSame(['Removed: 6.'], self::told($app, $environment, 'sign-in:forget'));
        self::assertSame(['Removed: 3.'], self::told($app, $environment, 'sign-in:forget', '--days=1'));
        self::assertSame(['--days must be greater than or equal to 1'], self::told($app, $environment, 'sign-in:forget', '--days=0'));
    }

    public function testTheConnectionIsOneAndIsOpenedWhenItIsAskedFor(): void
    {
        $app = new App(new DatabaseModule());
        $services = $app->start(self::environment(Driver::PostgreSql));

        self::assertSame($services->get(Connection::class), $services->get(Connection::class));
        self::assertSame([], $app->check()->problems);

        $services = $app->start(new Environment(['DATABASE_DSN' => 'pgsql:host=127.0.0.1;port=1']));
        $this->expectExceptionMessageMatches('/SQLSTATE/'); // nobody is there; and a database may be without a password
        $services->get(Connection::class);
    }

    public function testRowsBecomeObjects(): void
    {
        $query = static fn(Connection $connection): array => $connection->fetchAll((new Rows())->select(['to' => Sql::value('Anna')]), class: Letter::class);
        $environment = self::environment(Driver::PostgreSql);

        self::assertEquals([new Letter('Anna')], $query((new App(new DatabaseModule()))->start($environment)->get(Connection::class)));

        $mine = new class implements RowMapper {
            #[Override]
            public function map(array $row, string $class): object
            {
                throw new LogicException('of mine');
            }
        };
        $app = new App(new DatabaseModule(), new MarketModule(static function (Definition $module) use ($mine): void {
            $module->bind(RowMapper::class, $mine);
            $module->share(RowMapper::class);
        }));
        $this->expectExceptionMessage('of mine');
        $query($app->start($environment)->get(Connection::class));
    }

    public function testAnotherModuleMayGiveTheConnection(): void
    {
        $bind = static fn(Definition $module) => $module->bind(Connection::class, static fn(): Connection => throw new LogicException());
        $problems = static fn(Closure $define): int => \count((new App(new SyncModule(), new SharedModule($define)))->check()->problems);

        self::assertGreaterThan(0, $problems($bind), 'it is of that module only');
        self::assertSame(0, $problems(static function (Definition $module) use ($bind): void {
            $bind($module);
            $module->share(Connection::class);
        }));
    }

    public function testTheAddressOfTheDatabaseIsChecked(): void
    {
        self::assertCount(1, (new App(new DatabaseModule()))->check(new Environment(['DATABASE_DSN' => 'sqlite::memory:']))->problems);
    }

    public function testThereIsAlwaysAClock(): void
    {
        $before = new DateTimeImmutable();
        $clock = (new App())->start(new Environment([]))->get(ClockInterface::class);
        $now = $clock->now();

        self::assertInstanceOf(SystemClock::class, $clock);
        self::assertSame('UTC', $now->getTimezone()->getName());
        self::assertGreaterThanOrEqual($before, $now);
        self::assertLessThanOrEqual(new DateTimeImmutable(), $now);
    }

    /** @param null|Closure(Definition): void $more */
    private static function doors(?Closure $more = null): App
    {
        return new App(
            new DatabaseModule(),
            new SignInModule(),
            new SharedModule(static function (Definition $module) use ($more): void {
                $module->bind(ResponseFactoryInterface::class, Psr17Factory::class);
                $module->bind(StreamFactoryInterface::class, Psr17Factory::class);
                $module->share(Clock::class);

                if ($more !== null) {
                    $more($module);
                }
            }),
            new CatalogModule(static function (Definition $module): void {
                $module->uses(SharedModule::class);
                $module->bind(Names::class, NamesInDatabase::class);
                $module->share(Names::class);
            }),
            new MarketModule(static function (Definition $module): void {
                $module->uses(SignInModule::class, CatalogModule::class);
                $module->sync(Shelf::class);
                $module->routes(SignedIn::class, new RoomRoutes('/room'));
                $module->routes(SignedInByCookie::class, new RoomRoutes('/page'));
                $module->route('POST', '/door', Door::class, new ForEveryone());
                $module->route('DELETE', '/door', Door::class, new ForEveryone());
            }),
        );
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     */
    private static function whoAsks(RequestHandlerInterface $entry, array $headers = [], array $cookies = []): string
    {
        $request = new ServerRequest('POST', '/sync/read', ['Sync-Protocol' => '1', ...$headers], '{"reads":{"all":{"name":"offers","select":{"owner":true}}}}');

        return (string) $entry->handle($request->withCookieParams($cookies))->getBody();
    }

    /**
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     *
     * @return array{int, string}
     */
    private static function enter(RequestHandlerInterface $entry, string $path, array $headers = [], array $cookies = []): array
    {
        $answer = $entry->handle((new ServerRequest('GET', $path, $headers))->withCookieParams($cookies));

        return [$answer->getStatusCode(), (string) $answer->getBody()];
    }

    private static function app(): App
    {
        return new App(
            new DatabaseModule(),
            new SyncModule(),
            new SharedModule(static function (Definition $module): void {
                $module->bind(Accounts::class, Users::class);
                $module->bind(ClockInterface::class, Watch::class);
                $module->share(ClockInterface::class);
                $module->bind(ResponseFactoryInterface::class, Psr17Factory::class);
                $module->bind(StreamFactoryInterface::class, Psr17Factory::class);
            }),
            new MarketModule(static fn(Definition $module) => $module->sync(Desk::class)),
        );
    }

    /** The place of the tests is a schema of its own in PostgreSQL, and a database in MySQL. */
    private static function environment(Driver $driver): Environment
    {
        $place = 'test' . (int) getenv('TEST_TOKEN');

        return new Environment([
            'DATABASE_DSN' => $driver === Driver::MySql ? (string) preg_replace('/dbname=\w+/', "dbname={$place}", $driver->setting()) : "{$driver->setting()};options=--search_path={$place}",
            'DATABASE_USER' => $driver->setting('_USER'),
            'DATABASE_PASSWORD' => $driver->setting('_PASSWORD'),
            'SYNC_SECRET' => '0123456789abcdef',
        ]);
    }

    /** @return list<string> what the command has said, the errors too */
    private static function told(App $app, Environment $environment, string ...$words): array
    {
        $output = new MemoryOutput();
        $app->console($environment, $output)->run(['console', ...array_values($words)]);

        return [...$output->errors(), ...$output->lines()];
    }
}
