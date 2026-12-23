<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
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
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Shop\Shared\Users;
use EugeneErg\Framework\Tests\Shop\Shared\Watch;
use EugeneErg\Framework\Tests\Sync\Database as SyncDatabase;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\PreparerPdo\Connection;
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
