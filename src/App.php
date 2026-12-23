<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use EugeneErg\AssertContainer\Container;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\Modules\Borders;
use EugeneErg\Framework\Modules\ClassKey;
use EugeneErg\Framework\Modules\ModuleMap;
use LogicException;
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
        $problems = [...$this->map->problems, ...$this->wrongSettings($environment)];

        if ($problems !== []) {
            throw new WrongApplication($problems);
        }

        $given = $this->map->given;

        foreach ($this->map->settings as $class) {
            $given[$class] = $environment->data($class); // @phpstan-ignore missingType.checkedException (they are checked above)
        }

        return new Container($given);
    }

    /**
     * Checks the whole application: the wiring of its services and the borders of its modules. Nothing is made and nothing
     * is connected to, so it is for CI. The values of the settings are checked only with an environment.
     */
    public function check(?Environment $environment = null): Report
    {
        $shared = [];

        foreach ($this->map->modules() as $module) {
            $shared = [...$shared, ...$module->shares()];
        }

        $inspection = (new Container($this->map->given))->inspect(...$shared);
        $wiring = array_filter( // what the settings need comes from the environment: it is told below
            $inspection->problems,
            fn(Problem $problem): bool => array_intersect_key($this->map->settings, array_flip(array_map(ClassKey::of(...), [$problem->class, ...$problem->chain]))) === [],
        );

        return new Report([
            ...$this->map->problems,
            ...(new Borders($this->map))->problems($inspection->needs),
            ...$wiring,
            ...$this->wrongSettings($environment),
        ], $inspection->unchecked);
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
