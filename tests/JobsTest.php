<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use EugeneErg\AssertConsole\MemoryOutput;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Database\DatabaseModule;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Jobs\JobsModule;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogModule;
use EugeneErg\Framework\Tests\Shop\Market\AnotherPost;
use EugeneErg\Framework\Tests\Shop\Market\Bell;
use EugeneErg\Framework\Tests\Shop\Market\CountLetters;
use EugeneErg\Framework\Tests\Shop\Market\Letter;
use EugeneErg\Framework\Jobs\WorkArguments;
use EugeneErg\Framework\Tests\Shop\Market\LoudPost;
use EugeneErg\Framework\Tests\Shop\Market\ShopWindow;
use EugeneErg\Jobs\Contracts\Store;
use stdClass;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Market\OnlyAnna;
use EugeneErg\Framework\Tests\Shop\Market\Post;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Shop\Shared\Watch;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Jobs\Contracts\Serializer;
use EugeneErg\Jobs\Jobs;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\PreparerPdo\Connection;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class JobsTest extends TestCase
{
    private Journal $log;

    #[Override]
    protected function setUp(): void
    {
        $this->log = new Journal();
    }

    #[DataProvider('provideTheWholeWayOfAJobCases')]
    public function testTheWholeWayOfAJob(Driver $driver): void
    {
        $database = new Database($driver);
        $database->clear();
        $database->connection->execute(new CreateTable(Post::letters()));
        $app = self::app(log: $this->log);
        $environment = self::environment($driver);

        self::assertSame([], self::texts($app->check($environment)->problems));
        self::assertSame([0, 'jobs:table', 'Done.'], self::told($app, $environment, 'migrate'));
        self::assertSame([0, 'Jobs: 0.'], self::told($app, $environment, 'jobs:work', '--once'));

        $services = $app->start($environment);
        $jobs = $services->get(Jobs::class);
        $connection = $services->get(Connection::class);

        try {
            $connection->transaction(static function () use ($jobs): never {
                $jobs->add(new Letter('undone'));

                throw new RuntimeException('It is undone.');
            });
        } catch (RuntimeException) {
        }

        $connection->transaction(static function () use ($jobs): void {
            $jobs->add(new Letter('anna'));
            $jobs->add(new CountLetters());
        });

        self::assertSame([1, "There are no jobs of the queue 'day'."], self::told($app, $environment, 'jobs:work', 'night', 'day', '--once'));
        self::assertSame([0, 'Jobs: 1.'], self::told($app, $environment, 'jobs:work', 'night', '--jobs=1'));
        self::assertSame(['counted by ' . CountLetters::class], $database->values('SELECT whom FROM letters'));
        self::assertSame([0, 'Jobs: 1.'], self::told($app, $environment, 'jobs:work', '--once'));
        self::assertContains('anna', $database->values('SELECT whom FROM letters'));
        self::assertSame(['every 0 4 * * *'], $database->values('SELECT job_key FROM jobs'));
        self::assertSame([], $this->log->lines);
    }

    /** @return iterable<string, array{Driver}> */
    public static function provideTheWholeWayOfAJobCases(): iterable
    {
        yield 'PostgreSQL' => [Driver::PostgreSql];

        yield 'MySQL' => [Driver::MySql];
    }

    public function testAPersonDecidesWhatToDoWithTheFailed(): void
    {
        $database = new Database(Driver::PostgreSql);
        $database->clear();
        $app = self::app(log: $this->log);
        $environment = self::environment(Driver::PostgreSql);
        self::told($app, $environment, 'migrate');
        self::assertSame([0, 'None has failed.'], self::told($app, $environment, 'jobs:failed'));
        $jobs = $app->start($environment)->get(Jobs::class);

        for ($number = 0; $number < 3; ++$number) {
            $jobs->add(new Letter('nowhere'));
        }

        self::assertSame([0, 'Jobs: 3.'], self::told($app, $environment, 'jobs:work', '--once'));
        self::assertCount(3, $this->log->lines);
        self::assertStringStartsWith("The job 'letter' has failed and waits for a person: EugeneErg\\Jobs\\GiveUp: Nobody lives there.", $this->log->lines[0] ?? '');

        $told = self::told($app, $environment, 'jobs:failed');
        self::assertCount(7, $told);
        self::assertMatchesRegularExpression('/^([0-9a-f]{32})  2026-01-02T03:04:05\+00:00  letter \{"to":"nowhere"\}$/D', (string) $told[1]);
        self::assertStringStartsWith('  attempts: 1, EugeneErg\Jobs\GiveUp: Nobody lives there. in ', (string) $told[2]);
        self::assertCount(3, self::told($app, $environment, 'jobs:failed', '--limit=1'));

        $id = substr((string) $told[1], 0, 32);
        self::assertSame([1, 'Name the jobs, or say --all.'], self::told($app, $environment, 'jobs:retry'));
        self::assertSame([1, 'Name the jobs, or say --all.'], self::told($app, $environment, 'jobs:retry', $id, '--all'));
        self::assertSame([1, 'There is no failed job other.', 'Jobs: 1.'], self::told($app, $environment, 'jobs:forget', 'other', $id));
        self::assertCount(5, self::told($app, $environment, 'jobs:failed'));
        self::assertSame([0, 'Jobs: 2.'], self::told($app, $environment, 'jobs:retry', '--all'));
        self::assertSame([0, 'None has failed.'], self::told($app, $environment, 'jobs:failed'));
        self::assertSame([0, 'Jobs: 2.'], self::told($app, $environment, 'jobs:work', '--jobs=2'));
        self::assertSame([0, 'Jobs: 2.'], self::told($app, $environment, 'jobs:forget', '--all'));
        self::assertSame([], $database->values("SELECT id FROM jobs WHERE name = 'letter'"));
    }

    public function testTheCommandsAreThereBeforeTheFirstJob(): void
    {
        (new Database(Driver::PostgreSql))->clear();
        $environment = self::environment(Driver::PostgreSql);
        $app = new App(new DatabaseModule(), new JobsModule());
        $app->console($environment, new MemoryOutput())->run(['console', 'migrate']);

        self::assertSame([], $app->check($environment)->problems);
        self::assertSame([0, 'Jobs: 0.'], self::told($app, $environment, 'jobs:work', '--once'));
        self::assertSame(['jobs:failed', 'jobs:forget', 'jobs:retry', 'jobs:work'], self::commands($app));
        self::assertSame(['jobs:failed', 'jobs:forget', 'jobs:retry', 'jobs:work'], self::commands(self::app()));
        self::assertSame([], self::commands(new App(new DatabaseModule())));
    }

    public function testAModuleMayWriteTheArgumentsItsOwnWay(): void
    {
        $database = new Database(Driver::PostgreSql);
        $database->clear();
        $app = self::app(static function (Definition $module): void {
            $module->jobs(Post::class);
            $module->bind(Serializer::class, new class implements Serializer {
                #[Override]
                public function write(object $arguments): array
                {
                    return ['own' => $arguments::class];
                }

                #[Override]
                public function read(string $class, array $values): object
                {
                    throw new LogicException('It is not read here.');
                }
            });
            $module->share(Serializer::class);
        });
        $environment = self::environment(Driver::PostgreSql);
        self::assertSame([], self::texts($app->check()->problems));
        self::told($app, $environment, 'migrate');
        $app->start($environment)->get(Jobs::class)->add(new CountLetters());

        self::assertSame(['{"own":"EugeneErg\\\Framework\\\Tests\\\Shop\\\Market\\\CountLetters"}'], $database->values('SELECT arguments FROM jobs'));
    }

    public function testHowLongAWorkerWorks(): void
    {
        self::assertSame([[], false, null, null, 128, 1], array_values(get_object_vars(new WorkArguments())));
        $app = self::app();
        $environment = new Environment([]);

        foreach (['jobs', 'seconds', 'megabytes', 'pause'] as $option) {
            self::assertSame([2, "--{$option} must be greater than or equal to 1"], self::told($app, $environment, 'jobs:work', "--{$option}=0"));
        }

        $database = new Database(Driver::PostgreSql);
        $database->clear();
        $environment = self::environment(Driver::PostgreSql);
        self::told($app, $environment, 'migrate');
        self::assertSame([0, 'Jobs: 0.'], self::told($app, $environment, 'jobs:work', '--seconds=1', '--megabytes=1', '--pause=1'));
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
        yield 'nowhere to keep them' => [
            ['Store: It cannot be built: say which class stands for it. (needed by Jobs, as store)'],
            new App(new DatabaseModule(), new MarketModule(static fn(Definition $module) => $module->jobs(Post::class))),
        ];

        yield 'nothing to do' => [
            ['OnlyAnna: It is given to the jobs, but has no public method with #[Job].'],
            self::app(static fn(Definition $module) => $module->jobs(Post::class, OnlyAnna::class)),
        ];

        yield 'two for one name' => [
            ["Jobs: AnotherPost::count(): the job 'letter' is already taken by Post::send()."],
            self::app(static fn(Definition $module) => $module->jobs(Post::class, AnotherPost::class)),
        ];

        yield 'no such class' => [
            ['Nothing: There is no such class.'],
            self::app(static fn(Definition $module) => $module->jobs('App\Nothing')), // @phpstan-ignore argument.type
        ];

        yield 'something is missing everywhere' => [
            [
                'ShopWindow: It cannot be built: say which class stands for it.',
                'Bell: It cannot be built: say which class stands for it. (needed by LoudPost, as bell)',
            ],
            self::app(static function (Definition $module): void {
                $module->share(Post::class, ShopWindow::class);
                $module->jobs(Post::class, LoudPost::class);
            }),
        ];

        yield 'of two modules' => [
            [
                "Jobs: AnotherPost::count(): the job 'letter' is already taken by Post::send().",
                'CatalogModule: It gives the jobs Post, which MarketModule does not share.',
                'CatalogModule: It gives the jobs LoudPost, which MarketModule does not share.',
            ],
            new App(new DatabaseModule(), new JobsModule(), new CatalogModule(static function (Definition $module): void {
                $module->jobs(Post::class, LoudPost::class);
            }), new MarketModule(static function (Definition $module): void {
                $module->bind(Bell::class, new class implements Bell {});
                $module->jobs(AnotherPost::class);
            })),
        ];

        yield 'who looks into the store' => [
            [],
            self::app(static function (Definition $module): void {
                $module->bind(stdClass::class, static fn(Store $store): stdClass => (object) ['failed' => $store->failed(1)]);
                $module->share(stdClass::class);
            }),
        ];

        yield 'of another module' => [
            ['CatalogModule: It gives the jobs Post, which MarketModule does not share.'],
            new App(new DatabaseModule(), new JobsModule(), new MarketModule(), new CatalogModule(static fn(Definition $module) => $module->jobs(Post::class))),
        ];
    }

    /** @param null|Closure(Definition): void $market */
    private static function app(?Closure $market = null, Journal $log = new Journal()): App
    {
        return new App(
            new DatabaseModule(),
            new JobsModule(),
            new SharedModule(static function (Definition $module) use ($log): void {
                $module->bind(LoggerInterface::class, $log);
                $module->bind(ClockInterface::class, Watch::class);
                $module->share(ClockInterface::class);
            }),
            new MarketModule($market ?? static fn(Definition $module) => $module->jobs(Post::class)),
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
        ]);
    }

    /** @return list<string> of the jobs */
    private static function commands(App $app): array
    {
        $output = new MemoryOutput();
        $app->console(new Environment([]), $output)->run(['console']);
        $names = array_map(static fn(string $line): string => explode(' ', trim($line))[0], $output->lines());

        return array_values(array_filter($names, static fn(string $name): bool => str_starts_with($name, 'jobs:')));
    }

    /** @return list<int|string> the exit code and what the command has said, the errors first */
    private static function told(App $app, Environment $environment, string ...$words): array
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
