<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use ArrayObject;
use Closure;
use Nyholm\Psr7\Factory\Psr17Factory;
use EugeneErg\AssertConsole\MemoryOutput;
use EugeneErg\Sync\Testing\Front;
use EugeneErg\Framework\Tests\Shop\Shared\Users;
use EugeneErg\Framework\Tests\Shop\Market\Desk;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Framework\Http\WebModule;
use EugeneErg\Framework\Sync\SyncModule;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Database\DatabaseModule;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Tests\Shop\Market\Flag;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Market\Megaphone;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Sync\Contracts\SignalSender;
use EugeneErg\Sync\Signals;
use EugeneErg\Sync\Topics;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class SignalsTest extends TestCase
{
    private const string SECRET = 'a secret of the tests';

    /** @var ArrayObject<int, string> */
    private ArrayObject $heard;
    private Journal $log;
    private string $books;

    #[Override]
    protected function setUp(): void
    {
        $this->heard = new ArrayObject();
        $this->log = new Journal();
        $this->books = (new Topics(self::SECRET))->hash('books');
    }

    public function testAllTheChannelsAreTold(): void
    {
        $app = $this->app(static fn(Definition $module) => $module->signals(Megaphone::class, Flag::class));
        self::assertSame([], self::texts($app->check(self::environment())->problems));

        $app->start(self::environment())->get(Signals::class)->changed('books');

        self::assertSame(["megaphone: {$this->books}", "flag: {$this->books}"], (array) $this->heard);
    }

    public function testTheCommandsOfSyncAreToldToo(): void
    {
        $base = new Sync\Database(Sync\Driver::PostgreSql);
        $base->clear();
        $app = new App(
            new WebModule(),
            new SyncModule(),
            new SharedModule(static function (Definition $module) use ($base): void {
                $module->bind(Accounts::class, Users::class);
                $module->share(Accounts::class);
                $module->bind(Connection::class, $base->connection);
                $module->share(Connection::class);
            }),
            new MarketModule(function (Definition $module): void {
                $module->bind(ArrayObject::class, $this->heard);
                $module->sync(Desk::class);
                $module->signals(Megaphone::class);
            }),
        );
        self::assertSame([], self::texts($app->check()->problems));
        $app->console(self::environment(), new MemoryOutput())->run(['console', 'migrate']);
        (new Front($app->http(self::environment()), new Psr17Factory(), ['User' => 'anna']))->run('close');

        self::assertSame(["megaphone: {$this->books}"], (array) $this->heard);
    }

    public function testNobodyIsToldInsideOfATransaction(): void
    {
        $services = $this->app(static fn(Definition $module) => $module->signals(Megaphone::class), new DatabaseModule())->start(self::environment());
        $signals = $services->get(Signals::class);
        $services->get(Connection::class)->transaction(static function () use ($signals): void {
            $signals->changed('books');
        });

        self::assertSame([], (array) $this->heard);
        self::assertStringContainsString('Signals::changed() is called inside of a transaction, so nobody is told', implode("\n", $this->log->lines));

        $signals->changed('books');

        self::assertSame(["megaphone: {$this->books}"], (array) $this->heard);
    }

    public function testAChannelMayBeBound(): void
    {
        $services = $this->app(static function (Definition $module): void {
            $module->signals(Flag::class);
            $module->bind(SignalSender::class, Megaphone::class);
        })->start(self::environment());
        $services->get(Signals::class)->changed('books');

        self::assertSame(["flag: {$this->books}", "megaphone: {$this->books}"], (array) $this->heard);
    }

    public function testAModuleMayPutTheSignalsTogetherItself(): void
    {
        $services = $this->app(static function (Definition $module): void {
            $module->signals(Flag::class);
            $module->bind(Signals::class, static fn(Megaphone $megaphone, LoggerInterface $log): Signals => new Signals(new Topics('another secret of the tests'), $log, $megaphone));
            $module->share(Signals::class);
        })->start(self::environment());
        $services->get(Signals::class)->changed('books');

        self::assertSame(['megaphone: ' . (new Topics('another secret of the tests'))->hash('books')], (array) $this->heard);
    }

    /**
     * @param list<string>              $expected
     * @param Closure(Definition): void $define
     */
    #[DataProvider('provideAMistakeOfTheDeveloperIsToldCases')]
    public function testAMistakeOfTheDeveloperIsTold(array $expected, Closure $define): void
    {
        self::assertSame($expected, self::texts((new App(new SharedModule($define), new MarketModule(static fn(Definition $module) => $module->bind(ArrayObject::class, static fn(): ArrayObject => new ArrayObject()))))->check()->problems));
    }

    /** @return iterable<string, array{list<string>, Closure(Definition): void}> */
    public static function provideAMistakeOfTheDeveloperIsToldCases(): iterable
    {
        yield 'another class' => [['Users: It is given to the signals, but is no SignalSender.'], static fn(Definition $module) => $module->signals(Users::class)]; // @phpstan-ignore argument.type

        yield 'no such class' => [['Nothing: There is no such class.'], static fn(Definition $module) => $module->signals('App\Nothing')]; // @phpstan-ignore argument.type

        yield 'of another module' => [['SharedModule: It gives the signals Megaphone, which MarketModule does not share.', 'SharedModule: It gives the signals Flag, which MarketModule does not share.'], static fn(Definition $module) => $module->signals(Megaphone::class, Flag::class)];
    }

    private static function environment(): Environment
    {
        return new Environment(['SYNC_SECRET' => self::SECRET, 'DATABASE_DSN' => (string) getenv('DATABASE_PGSQL'), 'DATABASE_USER' => (string) getenv('DATABASE_PGSQL_USER'), 'DATABASE_PASSWORD' => (string) getenv('DATABASE_PGSQL_PASSWORD')]);
    }

    /** @param Closure(Definition): void $define */
    private function app(Closure $define, DatabaseModule ...$others): App
    {
        return new App(...$others, ...[new MarketModule(function (Definition $module) use ($define): void {
            $module->bind(ArrayObject::class, $this->heard);
            $module->bind(LoggerInterface::class, $this->log);
            $module->share(LoggerInterface::class);
            $define($module);
        })]);
    }

    /**
     * @param list<Problem> $problems
     *
     * @return list<string>
     */
    private static function texts(array $problems): array
    {
        return array_map(static fn(Problem $problem): string => (string) preg_replace('/(?:\w+\\\)+(?=\w)/', '', $problem->text()), $problems);
    }
}
