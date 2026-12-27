<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use DateTimeImmutable;
use EugeneErg\AssertConsole\MemoryOutput;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Database\DatabaseHealth;
use EugeneErg\Framework\Database\DatabaseModule;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Health\HealthModule;
use EugeneErg\Framework\Http\WebModule;
use EugeneErg\Framework\Jobs\JobsModule;
use EugeneErg\Framework\Module;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogModule;
use EugeneErg\Framework\Tests\Shop\Market\Letter;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Market\Post;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Shop\Shared\Users;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Framework\Uploads\UploadsModule;
use EugeneErg\Jobs\Jobs;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Uploads\Contracts\Bytes;
use Nyholm\Psr7\ServerRequest;
use Override;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use stdClass;
use EugeneErg\Preparer\Exception\QueryException;
use EugeneErg\Preparer\Sql;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class HealthTest extends TestCase
{
    private const string NOW = '2026-03-01 12:00:00';

    private Journal $log;

    private string $folder;

    private string $now = self::NOW;

    #[Override]
    protected function setUp(): void
    {
        $this->log = new Journal();
        $this->folder = sys_get_temp_dir() . '/framework-' . bin2hex(random_bytes(8));
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ([...(array) glob("{$this->folder}/*/*"), ...(array) glob("{$this->folder}/*"), $this->folder] as $path) {
            is_dir((string) $path) ? rmdir((string) $path) : @unlink((string) $path);
        }
    }

    #[DataProvider('provideTheSiteIsWatchedCases')]
    public function testTheSiteIsWatched(Driver $driver): void
    {
        (new Database($driver))->clear();
        $app = $this->app(static fn(Definition $module) => $module->jobs(Post::class), new JobsModule());
        $environment = $this->environment($driver);

        self::assertSame([], self::texts($app->check($environment)->problems));
        self::assertSame(1, $this->told($app, $environment, 'health')[0]);
        self::assertStringContainsString('MigrationsHealth: jobs:table is not done: php console migrate:status.', implode("\n", $this->told($app, $environment, 'health')));
        self::assertSame([503, '{"status":"broken"}'], $this->shown($app, $environment));
        self::assertStringContainsString('MigrationsHealth: jobs:table is not done', implode("\n", $this->log->lines));

        $this->told($app, $environment, 'migrate');
        $this->log->lines = [];
        self::assertSame([0, 'All is well.'], $this->told($app, $environment, 'health'));
        self::assertSame([200, '{"status":"ok"}'], $this->shown($app, $environment));

        // a job that nobody does
        $app->start($environment)->get(Jobs::class)->add(new Letter('late'));
        $this->now = '2026-03-01 12:10:00';
        self::assertSame([0, 'All is well.'], $this->told($app, $environment, 'health'));
        $this->now = '2026-03-01 12:10:01';
        self::assertSame([1, 'EugeneErg\Framework\Jobs\JobsHealth: A job waits since 2026-03-01T12:00:00+00:00: jobs:work does not run, or has too much to do.'], $this->told($app, $environment, 'health'));
        self::assertSame([503, '{"status":"broken"}'], $this->shown($app, $environment));
        self::assertSame(['health: EugeneErg\Framework\Jobs\JobsHealth: A job waits since 2026-03-01T12:00:00+00:00: jobs:work does not run, or has too much to do.'], $this->log->lines);

        // of the jobs this code does not know nobody is guilty
        $another = $this->app(null, new JobsModule());
        self::assertSame([0, 'All is well.'], $this->told($another, $environment, 'health'));

        // the application may wait less
        $this->now = '2026-03-01 12:00:06';
        $impatient = $this->app(static fn(Definition $module) => $module->jobs(Post::class), new JobsModule(lateAfter: 5));
        self::assertSame(1, $this->told($impatient, $environment, 'health')[0]);

        // those that have failed for good wait for a human: the site works
        (new Database($driver))->connection->execute(Sql::statement("UPDATE jobs SET error = 'no post', failed_at = '2026-03-01 12:00:01'"));
        $this->now = '2026-03-01 13:00:00';
        $this->log->lines = [];
        self::assertSame([0, 'Look at it. EugeneErg\Framework\Jobs\JobsHealth: Some jobs have failed and wait for you: php console jobs:failed.'], $this->told($app, $environment, 'health'));
        self::assertSame([200, '{"status":"ok"}'], $this->shown($app, $environment));
        self::assertSame([], $this->log->lines);
    }

    /** @return iterable<string, array{Driver}> */
    public static function provideTheSiteIsWatchedCases(): iterable
    {
        foreach (Driver::cases() as $driver) {
            yield $driver->name => [$driver];
        }
    }

    public function testThereIsNoDatabase(): void
    {
        $app = $this->app(null);
        $environment = new Environment(['DATABASE_DSN' => 'pgsql:host=127.0.0.1;port=1;dbname=none', 'DATABASE_USER' => 'nobody', 'DATABASE_PASSWORD' => 'secret']);

        self::assertSame([503, '{"status":"broken"}'], $this->shown($app, $environment));
        self::assertCount(1, $this->log->lines);
        self::assertInstanceOf(PDOException::class, $this->log->exceptions[0] ?? null);
        self::assertStringStartsWith('health: EugeneErg\Framework\Database\DatabaseHealth: ', $this->log->lines[0]);
        self::assertStringNotContainsString('secret', $this->log->lines[0]);
    }

    public function testTheDatabaseIsLostAfterItWasFound(): void
    {
        $database = new Database(Driver::PostgreSql);
        $health = new DatabaseHealth($database->connection);
        self::assertNull($health->check()); // @phpstan-ignore staticMethod.alreadyNarrowedType (it does not throw)
        $id = $database->values('SELECT pg_backend_pid()')[0] ?? null;
        (new Database(Driver::PostgreSql))->values('SELECT pg_terminate_backend(' . (\is_int($id) ? $id : 0) . ')');

        $this->expectException(QueryException::class);
        $health->check();
    }

    public function testTheFolderOfTheFiles(): void
    {
        (new Database(Driver::PostgreSql))->clear();
        $app = $this->app(null, new UploadsModule());
        $environment = $this->environment(Driver::PostgreSql);
        $this->told($app, $environment, 'migrate');

        self::assertSame([0, 'All is well.'], $this->told($app, $environment, 'health'));
        self::assertSame([], glob("{$this->folder}/*/*"));

        $bytes = new Forgetful();
        $spoiled = $this->app(static fn(Definition $module) => $module->bind(Bytes::class, $bytes), new UploadsModule());
        self::assertSame([1, 'EugeneErg\Framework\Uploads\UploadsHealth: A file is not read as it was written.'], $this->told($spoiled, $environment, 'health'));

        self::assertCount(1, $bytes->written);
        self::assertSame($bytes->written, $bytes->deleted);

        $denied = $this->app(null, new UploadsModule());
        file_put_contents("{$this->folder}-file", '');
        self::assertSame(1, $this->told($denied, $this->environment(Driver::PostgreSql, ['UPLOADS_FOLDER' => "{$this->folder}-file"]), 'health')[0]);
        unlink("{$this->folder}-file");
    }

    public function testACheckOfTheApplication(): void
    {
        (new Database(Driver::PostgreSql))->clear();
        $environment = $this->environment(Driver::PostgreSql);
        $app = $this->app(static fn(Definition $module) => $module->health(Shop\Market\PostWorks::class, Shop\Market\PostSleeps::class));

        self::assertSame([], self::texts($app->check()->problems));
        self::assertSame([1, 'EugeneErg\Framework\Tests\Shop\Market\PostWorks: The post is closed.', 'Look at it. EugeneErg\Framework\Tests\Shop\Market\PostSleeps: It is night.'], $this->told($app, $environment, 'health'));

        $response = $app->http($environment)->handle(new ServerRequest('HEAD', '/health'));
        self::assertSame(503, $response->getStatusCode());
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    public function testTheAddressIsOfTheApplication(): void
    {
        (new Database(Driver::PostgreSql))->clear();
        $app = new App(new DatabaseModule(), new WebModule(), $this->shared(), new HealthModule('/up'));

        self::assertSame(200, $app->http($this->environment(Driver::PostgreSql))->handle(new ServerRequest('GET', '/up'))->getStatusCode());
        self::assertSame(404, $app->http($this->environment(Driver::PostgreSql))->handle(new ServerRequest('GET', '/health'))->getStatusCode());
    }

    public function testWhatIsWrong(): void
    {
        self::assertSame(
            'stdClass: It is given to health, but is no HealthCheck.',
            self::texts($this->app(static fn(Definition $module) => $module->health(stdClass::class))->check()->problems)[0] ?? null, // @phpstan-ignore argument.type
        );
        self::assertSame(
            [
                'CatalogModule: It gives health PostWorks, which MarketModule does not share.',
                'CatalogModule: It gives health PostSleeps, which MarketModule does not share.',
            ],
            self::texts($this->app(null, new CatalogModule(static fn(Definition $module) => $module->health(Shop\Market\PostWorks::class, Shop\Market\PostSleeps::class)))->check()->problems),
        );
    }

    /** @param null|Closure(Definition): void $market */
    private function app(?Closure $market, Module ...$more): App
    {
        return new App(new DatabaseModule(), new WebModule(), $this->shared(), new HealthModule(), new MarketModule($market ?? static function (): void {}), ...$more);
    }

    private function shared(): SharedModule
    {
        return new SharedModule(function (Definition $module): void {
            $module->bind(LoggerInterface::class, $this->log);
            $module->bind(ClockInterface::class, new class (fn(): string => $this->now) implements ClockInterface {
                /** @param Closure(): string $now */
                public function __construct(private readonly Closure $now) {}

                #[Override]
                public function now(): DateTimeImmutable
                {
                    return new DateTimeImmutable(($this->now)() . ' UTC');
                }
            });
            $module->bind(Accounts::class, Users::class);
            $module->share(Accounts::class, ClockInterface::class, LoggerInterface::class);
        });
    }

    /** @param array<string, string> $changed */
    private function environment(Driver $driver, array $changed = []): Environment
    {
        $place = 'test' . (int) getenv('TEST_TOKEN');

        return new Environment([
            'DATABASE_DSN' => $driver === Driver::MySql ? (string) preg_replace('/dbname=\w+/', "dbname={$place}", $driver->setting()) : "{$driver->setting()};options=--search_path={$place}",
            'DATABASE_USER' => $driver->setting('_USER'),
            'DATABASE_PASSWORD' => $driver->setting('_PASSWORD'),
            'UPLOADS_FOLDER' => $this->folder,
            ...$changed,
        ]);
    }

    /** @return array{int, string} */
    private function shown(App $app, Environment $environment): array
    {
        $response = $app->http($environment)->handle(new ServerRequest('GET', '/health'));

        return [$response->getStatusCode(), (string) $response->getBody()];
    }

    /** @return non-empty-list<int|string> the exit code and what the command has said, the errors first */
    private function told(App $app, Environment $environment, string ...$words): array
    {
        $output = new MemoryOutput();
        $code = $app->console($environment, $output)->run(['console', ...array_values($words)]);

        return [$code, ...$output->errors(), ...$output->lines()];
    }

    /**
     * @param list<Problem> $problems
     *
     * @return list<string> without the namespaces
     */
    private static function texts(array $problems): array
    {
        return array_map(static fn(Problem $problem): string => (string) preg_replace('/(?:\w+\\\)+(?=\w)/', '', $problem->text()), $problems);
    }
}
