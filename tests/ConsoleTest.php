<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use EugeneErg\AssertConsole\MemoryOutput;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogModule;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogSettings;
use EugeneErg\Framework\Tests\Shop\Catalog\Names;
use EugeneErg\Framework\Tests\Shop\Catalog\NamesInDatabase;
use EugeneErg\Framework\Tests\Shop\Catalog\Search;
use EugeneErg\Framework\Tests\Shop\Market\CountOffers;
use EugeneErg\Framework\Tests\Shop\Market\CreateOffers;
use EugeneErg\Framework\Tests\Shop\Market\CreatePrices;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Market\Offers;
use EugeneErg\Framework\Tests\Shop\Shared\Clock;
use EugeneErg\Framework\Tests\Shop\Shared\CreateUsers;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Shop\Shared\Users;
use EugeneErg\Framework\Tests\Shop\Shared\Watch;
use EugeneErg\PreparerPdo\Connection;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class ConsoleTest extends TestCase
{
    private MemoryOutput $output;

    #[Override]
    protected function setUp(): void
    {
        $this->output = new MemoryOutput();
    }

    public function testACommandOfAModuleTakesItsServices(): void
    {
        $app = new App(self::shared(), self::catalog(), self::market());

        self::assertSame([], self::texts($app->check()->problems));
        self::assertSame(7, $this->call($app, ['CATALOG_TOKEN' => 'abc'], 'offers:count'));
        self::assertSame([NamesInDatabase::class], $this->output->lines());
    }

    public function testTheListNeedsNoEnvironment(): void
    {
        self::assertSame(0, $this->call(new App(self::shared(), self::catalog(), self::market()), []));
        self::assertSame([
            '  check         Checks how the application is put together; makes nothing and connects to nothing',
            '  offers:count  Tells who names the offers',
        ], $this->output->lines());
    }

    public function testACommandIsNotDoneWithAWrongEnvironment(): void
    {
        $app = new App(self::shared(), self::catalog(), self::market());

        self::assertSame(1, $this->call($app, [], 'offers:count'));
        self::assertSame([CatalogSettings::class . ': CATALOG_TOKEN must exist'], $this->output->errors());
        self::assertSame(2, $this->call($app, [], 'offers:cuont'), 'it is called wrong, and that is told first');
    }

    public function testCheckTellsWhatIsWrong(): void
    {
        $app = new App(self::shared(), self::catalog(), self::market(static function (Definition $module): void {
            $module->bind(Offers::class, static fn(NamesInDatabase $names): Offers => new Offers($names));
        }));

        self::assertSame(1, $this->call($app, [], 'check'));
        self::assertSame(self::texts($app->check()->problems), self::short($this->output->errors()));
        self::assertNotSame([], $this->output->errors());
        self::assertSame([], $this->output->lines());
    }

    public function testCheckLooksIntoTheEnvironmentWhenItIsTold(): void
    {
        $app = new App(self::shared(), self::catalog(), self::market());

        self::assertSame(0, $this->call($app, [], 'check'));
        self::assertSame(['The application is put together right.'], $this->output->lines());
        self::assertSame(1, $this->call($app, [], 'check', '--settings'));
        self::assertSame([CatalogSettings::class . ': CATALOG_TOKEN must exist'], $this->output->errors());
    }

    public function testCheckTellsWhatItDoesNotSee(): void
    {
        $app = new App(self::catalog(static function (Definition $module): void {
            $module->bind(CatalogSettings::class, static fn(): CatalogSettings => throw new LogicException());
            $module->share(Search::class);
        }));

        self::assertSame(0, $this->call($app, [], 'check'));
        self::assertSame([
            'Not checked: Search: settings: a closure makes it, so its attributes are checked when it is built.',
            'The application is put together right.',
        ], self::short($this->output->lines()));
    }

    public function testWrongCommandsAreToldAndCheckStillWorks(): void
    {
        $app = new App(self::shared(), self::catalog(), self::market(static function (Definition $module): void {
            $module->command(Offers::class, NamesInDatabase::class, Users::class);
            $module->migrations(Offers::class, CreateUsers::class); // @phpstan-ignore argument.type
        }));
        $offers = 'Offers is given as a command, but has no #[Command(\'name\')].';

        self::assertSame(1, $this->call($app, [], 'offers:count'));
        self::assertContains($offers, self::short($this->output->errors()));

        self::assertSame(1, $this->call($app, [], 'check'));
        $told = self::short($this->output->errors());
        self::assertContains("EugeneErg\\AssertConsole\\Console: {$offers}", $told);
        self::assertContains('MarketModule: It gives the console NamesInDatabase, which CatalogModule does not share.', $told);
        self::assertContains('MarketModule: It gives the console Users, which SharedModule does not share.', $told);
        self::assertContains('MarketModule: It gives the migrations CreateUsers, which SharedModule does not share.', $told);
        self::assertContains('Offers: It is given to the migrations, but is no EugeneErg\Migrations\Migration.', $told);
        self::assertContains('PDO: It is not built by the container: give an object of it, or a closure which makes one. (needed by EugeneErg\PreparerPdo\Connection, as pdo)', $told);
        self::assertContains('Psr\Clock\ClockInterface: It cannot be built: say which class stands for it.', $told);
    }

    public function testAWrongClassIsToldOnce(): void
    {
        self::assertSame(
            ['EugeneErg\AssertConsole\Console: Nowhere: there is no such class.'],
            self::texts((new App(
                new SharedModule(static fn(Definition $module) => $module->command('Nowhere')), // @phpstan-ignore argument.type
                self::catalog(static fn(Definition $module) => $module->command()),
            ))->check()->problems),
        );
    }

    public function testWhatACommandNeedsIsChecked(): void
    {
        self::assertSame(
            ['Names: It cannot be built: say which class stands for it. (needed by CountOffers → Offers, as names)'],
            self::texts((new App(new MarketModule(static fn(Definition $module) => $module->command(CountOffers::class))))->check()->problems),
        );
    }

    public function testMigrationsAreDoneInTheOrderOfTheModules(): void
    {
        $base = new Database();
        $app = self::withMigrations($base);

        self::assertSame([], self::texts($app->check()->problems));
        self::assertSame(0, $this->call($app, [], 'migrate:status'));
        self::assertSame(['shared:users: waits', 'market:offers: waits', 'market:prices: waits'], $this->output->lines());

        self::assertSame(0, $this->call($app, [], 'migrate'));
        self::assertSame(['shared:users', 'market:offers', 'market:prices', 'Done.'], $this->output->lines());
        self::assertSame(['users', 'offers', 'prices'], $base->values("SELECT relname FROM pg_class WHERE relkind = 'r' AND relnamespace = current_schema()::regnamespace AND relname <> 'applied_migrations' ORDER BY oid"));

        self::assertSame(0, $this->call($app, [], 'migrate'));
        self::assertSame(['There is nothing to do.'], $this->output->lines());
    }

    public function testTheStatusOfMigrations(): void
    {
        $base = new Database();
        $app = self::withMigrations($base);
        $this->call($app, [], 'migrate');
        $base->pdo->exec("UPDATE applied_migrations SET name = 'thrown' WHERE name = 'market:offers'");
        $base->pdo->exec("UPDATE applied_migrations SET done_at = NULL, steps = 3 WHERE name = 'market:prices'");
        $base->pdo->exec("INSERT INTO applied_migrations VALUES ('market:offers', 2, true, NULL)");

        self::assertSame(0, $this->call($app, [], 'migrate:status'));
        self::assertSame([
            'shared:users: done 2026-01-02 03:04:05',
            'market:offers: interrupted after 2 steps: see migrate:settle --help',
            'market:prices: waits, 3 steps are done',
            'thrown: done, but no module has it',
        ], $this->output->lines());
    }

    public function testAnInterruptedMigrationIsSettled(): void
    {
        $base = new Database();
        $app = self::withMigrations($base);
        $this->call($app, [], 'migrate');
        $base->pdo->exec("UPDATE applied_migrations SET done_at = NULL, steps = 0, begun = true WHERE name = 'market:prices'");

        self::assertSame(1, $this->call($app, [], 'migrate'));
        self::assertSame([
            'Step 1 of the migration market:prices was begun, and it is not known whether it is done.',
            'Look into the database, and tell it: migrate:settle market:prices --done, or --done=false to do the step again.',
        ], $this->output->errors());

        self::assertSame(2, $this->call($app, [], 'migrate:settle', 'market:prices'), 'it has to be said');
        self::assertSame(['--done must exist'], $this->output->errors());
        self::assertSame(0, $this->call($app, [], 'migrate:settle', 'market:prices', '--done'));
        self::assertSame(1, $this->call($app, [], 'migrate:settle', 'market:prices', '--done'));
        self::assertSame(['The migration market:prices is not interrupted.'], $this->output->errors());

        self::assertSame(0, $this->call($app, [], 'migrate'));
        self::assertSame(['market:prices', 'Done.'], $this->output->lines());
    }

    public function testWhatTheDatabaseHasIsAssumed(): void
    {
        $base = new Database();
        $app = self::withMigrations($base);

        self::assertSame(2, $this->call($app, [], 'migrate:assume'));
        self::assertSame(1, $this->call($app, [], 'migrate:assume', 'nothing'));
        self::assertSame(['There is no migration nothing.'], $this->output->errors());
        self::assertSame(0, $this->call($app, [], 'migrate:assume', 'shared:users', 'market:prices'));
        self::assertSame(0, $this->call($app, [], 'migrate'));
        self::assertSame(['market:offers', 'Done.'], $this->output->lines());
    }

    public function testModulesInACircleDoNotHangTheMigrations(): void
    {
        $app = new App(
            new SharedModule(static function (Definition $module): void {
                $module->uses(MarketModule::class, CatalogModule::class);
                $module->migrations(CreateUsers::class);
            }),
            new MarketModule(static function (Definition $module): void {
                $module->uses(SharedModule::class);
                $module->migrations(CreateOffers::class);
            }),
        );

        self::assertSame(0, $this->call($app, []));
        self::assertCount(5, $this->output->lines());
    }

    /** @param array<string, string> $environment */
    private function call(App $app, array $environment, string ...$words): int
    {
        $this->output = new MemoryOutput();

        return $app->console(new Environment($environment), $this->output)->run(['console', ...array_values($words)]);
    }

    private static function withMigrations(Database $base): App
    {
        return new App(
            new MarketModule(static function (Definition $module): void {
                $module->uses(SharedModule::class);
                $module->migrations(CreateOffers::class, CreatePrices::class);
            }),
            new SharedModule(static function (Definition $module) use ($base): void {
                $module->bind(Connection::class, static fn(): Connection => new Connection($base->pdo));
                $module->bind(ClockInterface::class, Watch::class);
                $module->migrations(CreateUsers::class);
            }),
        );
    }

    private static function shared(): SharedModule
    {
        return new SharedModule(static fn(Definition $module) => $module->share(Clock::class));
    }

    /** @param null|Closure(Definition): void $define */
    private static function catalog(?Closure $define = null): CatalogModule
    {
        return new CatalogModule($define ?? static function (Definition $module): void {
            $module->uses(SharedModule::class);
            $module->settings(CatalogSettings::class);
            $module->bind(Names::class, NamesInDatabase::class);
            $module->share(Names::class);
        });
    }

    /** @param null|Closure(Definition): void $more */
    private static function market(?Closure $more = null): MarketModule
    {
        return new MarketModule(static function (Definition $module) use ($more): void {
            $module->uses(CatalogModule::class);
            $module->command(CountOffers::class);

            if ($more !== null) {
                $more($module);
            }
        });
    }

    /**
     * @param list<Problem> $problems
     *
     * @return list<string>
     */
    private static function texts(array $problems): array
    {
        return self::short(array_map(static fn(Problem $problem): string => $problem->text(), $problems));
    }

    /**
     * @param list<string> $texts
     *
     * @return list<string>
     */
    private static function short(array $texts): array
    {
        return array_map(static fn(string $text): string => (string) preg_replace('/EugeneErg\\\Framework\\\Tests\\\Shop\\\(\w+\\\)+/', '', $text), $texts);
    }
}
