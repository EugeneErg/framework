<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use EugeneErg\AssertConsole\Output;
use EugeneErg\AssertConsole\StandardOutput;
use EugeneErg\AssertContainer\Container;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\Console\Entry as Console;
use EugeneErg\Framework\Http\Around;
use EugeneErg\Framework\Cors\Cors;
use EugeneErg\Framework\Http\Entry;
use EugeneErg\Framework\Modules\Addresses;
use EugeneErg\Framework\Modules\Asked;
use EugeneErg\Framework\Modules\Borders;
use EugeneErg\Framework\Modules\ClassKey;
use EugeneErg\Framework\Modules\HealthChecks;
use EugeneErg\Framework\Modules\ModuleMap;
use EugeneErg\Framework\Http\Site;
use EugeneErg\Framework\Http\Watch;
use Laminas\HttpHandlerRunner\Emitter\SapiStreamEmitter;
use LogicException;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionClass;
use ReflectionException;

/**
 * An application is the list of its modules. One file tells it to the site, the console and the tests:
 *
 *     return new App(new SharedModule(), new CatalogModule());
 */
final readonly class App
{
    private ModuleMap $map;

    public function __construct(Module ...$modules)
    {
        $this->map = new ModuleMap($modules);
    }

    /**
     * The services, ready to be asked for. The settings of all the modules are checked now, and not when somebody needs them.
     *
     * @throws WrongApplication
     */
    public function start(Environment $environment): Container
    {
        return $this->services($environment, []);
    }

    /**
     * The entry for the requests of the net. One process may give it many of them.
     *
     * @throws WrongApplication
     */
    public function http(Environment $environment): RequestHandlerInterface
    {
        $addresses = new Addresses($this->map);

        $services = $this->services($environment, $addresses->problems);
        $entry = new Entry($services, $addresses->routes, $this->map->syncs);

        return new Watch(isset($this->map->given[Cors::class]) ? new Around($services->get(Cors::class), $entry) : $entry, $services);
    }

    /**
     * Answers the request PHP has come with: all that public/index.php has to do.
     *
     * @infection-ignore-all it only reads the globals and writes the answer; what it does with them is of Site
     */
    public function serve(Environment $environment): void
    {
        $factory = new Psr17Factory();
        $request = (new ServerRequestCreator($factory, $factory, $factory, $factory))->fromGlobals();

        // by pieces: a video may be larger than the memory
        (new SapiStreamEmitter(65_536))->emit((new Site($this, $environment))->handle($request));
    }

    /**
     * The commands of the modules and those of the framework. The services are made when a command needs them, so the
     * list of the commands and "check" do without an environment.
     */
    public function console(Environment $environment, Output $output = new StandardOutput()): Commands
    {
        return new Console($this, $this->map, $environment, $output);
    }

    /**
     * Checks the whole application: the wiring of its services, the borders of its modules, its addresses and what it gives
     * to sync. Nothing is made and nothing is connected to, so it is for CI. The values of the settings are checked only
     * with an environment.
     */
    public function check(?Environment $environment = null): Report
    {
        $addresses = new Addresses($this->map);
        $services = new Container($this->map->given);
        $asked = new Asked($this->map, $addresses->routes, $services);
        $inspection = $services->inspect(...$asked->classes);
        $wiring = array_filter( // what the settings need comes from the environment: it is told below
            $inspection->problems,
            fn(Problem $problem): bool => array_intersect_key($this->map->settings, array_flip(array_map(ClassKey::of(...), [$problem->class, ...$problem->chain]))) === [],
        );

        return new Report([
            ...$this->map->problems,
            ...$addresses->problems,
            ...$asked->problems,
            ...(new Borders($this->map))->problems($inspection->needs),
            ...$wiring,
            ...$this->wrongSettings($environment),
        ], $inspection->unchecked);
    }

    /**
     * @param list<Problem> $problems
     *
     * @throws WrongApplication
     */
    private function services(Environment $environment, array $problems): Container
    {
        $problems = [...$this->map->problems, ...$problems, ...$this->wrongSettings($environment)];

        if ($problems !== []) {
            throw new WrongApplication($problems);
        }

        $given = $this->map->given;

        foreach ($this->map->settings as $class) {
            $given[$class] = $environment->data($class); // @phpstan-ignore missingType.checkedException (they are checked above)
        }

        $checks = $given[HealthChecks::class] = new HealthChecks($this->map);
        $services = new Container($given);
        $checks->takeFrom($services);

        return $services;
    }

    /** @return list<Problem> without an environment, only of the classes themselves */
    private function wrongSettings(?Environment $environment): array
    {
        $problems = [];

        foreach ($this->map->settings as $class) {
            try {
                $violations = (new ReflectionClass($class))->isInstantiable()
                    ? ($environment ?? new Environment([]))->violations($class)
                    : throw new LogicException('It cannot be made of variables: it is no class with a public constructor.');

                if ($environment !== null && $violations === []) {
                    $environment->hydrate($class); // @phpstan-ignore missingType.checkedException (its constructor may refuse the values too, by a LogicException)
                }
            } catch (LogicException|ReflectionException $exception) {
                $problems[] = new Problem($class, $exception->getMessage());

                continue;
            }

            foreach ($environment === null ? [] : $violations as $violation) {
                $problems[] = new Problem($class, $violation->message);
            }
        }

        return $problems;
    }
}
