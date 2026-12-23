<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use ArrayObject;
use Closure;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogModule;
use EugeneErg\Framework\Tests\Shop\Catalog\CatalogSettings;
use EugeneErg\Framework\Tests\Shop\Catalog\Names;
use EugeneErg\Framework\Tests\Shop\Catalog\NamesInDatabase;
use EugeneErg\Framework\Tests\Shop\Catalog\Search;
use EugeneErg\Framework\Tests\Shop\Catalog\Tree\Tree;
use EugeneErg\Framework\Tests\Shop\Catalog\Tree\TreeModule;
use EugeneErg\Framework\Tests\Shop\Market\AnotherModule;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Market\NamesInMarket;
use EugeneErg\Framework\Tests\Shop\Market\Offers;
use EugeneErg\Framework\Tests\Shop\Market\ShopWindow;
use EugeneErg\Framework\Tests\Shop\Shared\Clock;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\WrongApplication;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PDO;
use PHPUnit\Framework\TestCase;
use stdClass;
use LogicException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class AppTest extends TestCase
{
    public function testModulesMakeOneApplication(): void
    {
        $app = new App(self::shared(), self::catalog(), self::market());
        self::assertSame([], self::texts($app->check()->problems));

        $services = $app->start(new Environment(['CATALOG_TOKEN' => 'abc', 'CATALOG_LIMIT' => '5']));
        $names = $services->get(Offers::class)->names;
        self::assertInstanceOf(NamesInDatabase::class, $names);
        self::assertSame($services->get(Clock::class), $names->clock);
        self::assertSame(5, $services->get(Search::class)->settings->limit);
        self::assertSame('abc', $services->get(CatalogSettings::class)->token->reveal());
    }

    public function testTheSettingsAreCheckedAtTheStartThoughNobodyNeedsThem(): void
    {
        $app = new App(self::shared(), self::catalog());
        $environment = new Environment(['CATALOG_LIMIT' => '500']);
        $expected = ['CatalogSettings: CATALOG_TOKEN must exist', 'CatalogSettings: CATALOG_LIMIT must be greater than or equal to 1 and less than or equal to 100'];

        self::assertSame([], self::texts($app->check()->problems), 'there are no secrets in CI');
        self::assertSame($expected, self::texts($app->check($environment)->problems));

        try {
            $app->start($environment);
            self::fail('It has started.');
        } catch (WrongApplication $exception) {
            self::assertSame($expected, self::texts($exception->problems));
            self::assertStringContainsString('CATALOG_TOKEN must exist' . PHP_EOL, $exception->getMessage());
        }
    }

    public function testAnOfferIsTakenWhenNobodyBinds(): void
    {
        $offer = static function (Definition $module): void {
            $module->offer(ArrayObject::class, new ArrayObject(['offered']));
            $module->share(ArrayObject::class);
        };
        $bind = static function (Definition $module): void {
            $module->bind(ArrayObject::class, new ArrayObject(['bound']));
        };
        $get = static function (App $app): array {
            self::assertSame([], self::texts($app->check()->problems));

            return $app->start(new Environment([]))->get(ArrayObject::class)->getArrayCopy();
        };

        self::assertSame(['offered'], $get(new App(new CatalogModule($offer))));
        self::assertSame(['bound'], $get(new App(new CatalogModule($offer), new MarketModule($bind))));
        self::assertSame(['bound'], $get(new App(new MarketModule($bind), new CatalogModule($offer))));
    }

    public function testItDoesNotStartWhenTheModulesDoNotAgree(): void
    {
        $this->expectException(WrongApplication::class);
        $this->expectExceptionMessage('It is in the application twice.');
        (new App(new SharedModule(), new SharedModule()))->start(new Environment([]));
    }

    public function testWhatIsSeenOnlyWhenItIsMade(): void
    {
        $app = new App(new CatalogModule(static function (Definition $module): void {
            $module->bind(CatalogSettings::class, static fn(): CatalogSettings => throw new LogicException());
            $module->share(Search::class);
        }));

        self::assertSame(['Search: settings: a closure makes it, so its attributes are checked when it is built.'], self::texts($app->check()->unchecked));
    }

    /** @param list<string> $expected */
    #[DataProvider('provideAMistakeOfTheDeveloperIsToldCases')]
    public function testAMistakeOfTheDeveloperIsTold(array $expected, Module ...$modules): void
    {
        self::assertSame($expected, self::texts((new App(...$modules))->check()->problems));
    }

    /** @return iterable<string, array<int, list<string>|Module>> */
    public static function provideAMistakeOfTheDeveloperIsToldCases(): iterable
    {
        yield 'no implementation' => [
            ['Names: It cannot be built: say which class stands for it.'],
            new CatalogModule(static fn(Definition $module) => $module->share(Names::class)),
        ];

        yield 'two implementations' => [
            ['Names: Both CatalogModule and MarketModule tell how to make it: leave it to one of them.', 'PDO: It is not built by the container: give an object of it, or a closure which makes one.'],
            self::shared(), self::catalog(), self::market(static function (Definition $module): void {
                $module->bind('\\' . Names::class, NamesInMarket::class);
                $module->bind(PDO::class, []);
            }),
        ];

        yield 'told twice, in another case' => [
            ['stdclass: CatalogModule tells twice how to make it.'],
            new CatalogModule(static function (Definition $module): void {
                $module->bind(stdClass::class, new stdClass());
                $module->bind('stdclass', new stdClass());
            }),
        ];

        yield 'shared by two and made by none' => [
            ['Names: It cannot be built: say which class stands for it.', 'ShopWindow: It cannot be built: say which class stands for it.'],
            new CatalogModule(static fn(Definition $module) => $module->share(Names::class)),
            new MarketModule(static fn(Definition $module) => $module->share(ShopWindow::class)),
        ];

        yield 'two circles' => [
            ['SharedModule: The modules use each other in a circle: SharedModule → SharedModule.', 'CatalogModule: The modules use each other in a circle: CatalogModule → CatalogModule.'],
            new SharedModule(static fn(Definition $module) => $module->uses(SharedModule::class)),
            new CatalogModule(static fn(Definition $module) => $module->uses(CatalogModule::class)),
        ];

        yield 'offered by two' => [
            ['Names: Both CatalogModule and MarketModule offer it: say by bind() how to make it.'],
            self::shared(),
            new CatalogModule(static function (Definition $module): void {
                $module->uses(SharedModule::class);
                $module->offer(Names::class, NamesInDatabase::class);
            }),
            new MarketModule(static fn(Definition $module) => $module->offer('\\' . Names::class, NamesInMarket::class)),
        ];

        yield 'an offer of what is of another' => [
            ['MarketModule: It offers Names, which CatalogModule does not share.', 'MarketModule: It offers Tree, which CatalogModule does not share.'],
            new CatalogModule(),
            new MarketModule(static function (Definition $module): void {
                $module->offer(Names::class, NamesInMarket::class);
                $module->offer(Tree::class, []);
            }),
        ];

        yield 'told twice' => [
            ['Clock: SharedModule tells twice how to make it.'],
            new SharedModule(static function (Definition $module): void {
                $module->bind(Clock::class, []);
                $module->bind(Clock::class, new Clock());
            }),
        ];

        yield 'what is not shared' => [
            ['MarketModule: Its Offers takes Names, which CatalogModule does not share.'],
            self::shared(),
            new CatalogModule(static function (Definition $module): void {
                $module->uses(SharedModule::class);
                $module->bind(Names::class, NamesInDatabase::class);
            }),
            self::market(),
        ];

        yield 'what is not said to be used' => [
            ['MarketModule: Its Offers takes Names of CatalogModule, but does not say uses(CatalogModule).'],
            self::shared(), self::catalog(), new MarketModule(static fn(Definition $module) => $module->share(Offers::class)),
        ];

        yield 'what a used module uses itself' => [
            ['MarketModule: Its stdClass takes Clock of SharedModule, but does not say uses(SharedModule).'],
            self::shared(), self::catalog(), self::market(static fn(Definition $module) => $module->bind(stdClass::class, static fn(Clock $clock): stdClass => (object) [$clock])),
        ];

        yield 'an implementation for what is not shared' => [
            ['MarketModule: It tells how to make Names, which CatalogModule does not share.'],
            new CatalogModule(), new MarketModule(static function (Definition $module): void {
                $module->uses(CatalogModule::class);
                $module->bind(Names::class, NamesInMarket::class);
            }),
        ];

        yield 'an implementation for what another module asks for' => [
            [],
            new CatalogModule(static fn(Definition $module) => $module->share(Names::class)),
            self::market(static fn(Definition $module) => $module->bind(Names::class, NamesInMarket::class)),
        ];

        yield 'a class of a library belongs to who makes it' => [
            ['CatalogModule: Its Names takes ArrayObject, which SharedModule does not share.'],
            new SharedModule(static fn(Definition $module) => $module->bind(ArrayObject::class, new ArrayObject())),
            new CatalogModule(static function (Definition $module): void {
                $module->uses(SharedModule::class);
                $module->bind(Names::class, static fn(ArrayObject $rows): NamesInMarket => new NamesInMarket());
            }),
        ];

        yield 'a class of a library nobody makes is free' => [
            [],
            new CatalogModule(static fn(Definition $module) => $module->bind(Names::class, static fn(Environment|Clock|null $any = null): NamesInMarket => new NamesInMarket())),
        ];

        yield 'shares what is not its own' => [
            ['MarketModule: It shares Clock, which is not its own.', 'MarketModule: It shares ArrayObject, which is not its own.', 'ArrayObject: It is not built by the container: give an object of it, or a closure which makes one.'],
            self::shared(), new MarketModule(static fn(Definition $module) => $module->share(Clock::class, ArrayObject::class)),
        ];

        yield 'a module inside a module' => [
            ['CatalogModule: Its stdClass takes Tree, which TreeModule does not share.'],
            new TreeModule(),
            new CatalogModule(static function (Definition $module): void {
                $module->uses(TreeModule::class);
                $module->bind(stdClass::class, static fn(Tree $tree): stdClass => (object) [$tree]);
            }),
        ];

        yield 'a module inside a module, after it' => [
            ['CatalogModule: Its stdClass takes Tree, which TreeModule does not share.'],
            new CatalogModule(static fn(Definition $module) => $module->bind(stdClass::class, static fn(Tree $tree): stdClass => (object) [$tree])),
            new TreeModule(),
        ];

        yield 'a module that is not there' => [
            ['CatalogModule: It uses SharedModule, which is not in the application: add it to new App(...).', 'CatalogModule: It uses MarketModule, which is not in the application: add it to new App(...).'],
            new CatalogModule(static fn(Definition $module) => $module->uses(SharedModule::class, MarketModule::class)),
        ];

        yield 'a module twice' => [['SharedModule: It is in the application twice.', 'CatalogModule: It is in the application twice.'], new SharedModule(), new SharedModule(), new CatalogModule(), new CatalogModule()];

        yield 'two modules in one namespace' => [
            ['AnotherModule: It is in one namespace with MarketModule: a module owns the classes of its namespace, so give each its own.'],
            new MarketModule(), new AnotherModule(),
        ];

        yield 'a circle' => [
            ['CatalogModule: The modules use each other in a circle: CatalogModule → MarketModule → CatalogModule.'],
            new SharedModule(static fn(Definition $module) => $module->uses(CatalogModule::class)),
            new CatalogModule(static fn(Definition $module) => $module->uses(MarketModule::class)),
            new MarketModule(static fn(Definition $module) => $module->uses(CatalogModule::class)),
        ];

        yield 'settings of no class' => [
            ['App\Nothing: Class "App\Nothing" does not exist', 'Names: It cannot be made of variables: it is no class with a public constructor.'],
            new CatalogModule(static fn(Definition $module) => $module->settings('App\Nothing', Names::class)), // @phpstan-ignore argument.type
        ];
    }

    public function testAnAnonymousModuleOwnsOnlyWhatItMakes(): void
    {
        $module = new class implements Module {
            #[Override]
            public function define(Definition $module): void
            {
                $module->bind(Names::class, NamesInMarket::class);
                $module->share(Names::class, Offers::class);
            }
        };
        $another = new class implements Module {
            #[Override]
            public function define(Definition $module): void {}
        };

        $problems = self::texts((new App($module, $another))->check()->problems);
        self::assertCount(1, $problems);
        self::assertStringEndsWith('It shares Offers, which is not its own.', $problems[0]);
    }

    private static function shared(): SharedModule
    {
        return new SharedModule(static fn(Definition $module) => $module->share(Clock::class));
    }

    private static function catalog(): CatalogModule
    {
        return new CatalogModule(static function (Definition $module): void {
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
            $module->share(Offers::class);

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
        return array_map(static fn(Problem $problem): string => (string) preg_replace('/EugeneErg\\\Framework\\\Tests\\\Shop\\\(\w+\\\)+/', '', $problem->text()), $problems);
    }
}
