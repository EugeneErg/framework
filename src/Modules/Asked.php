<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use EugeneErg\AssertContainer\Problem;
use EugeneErg\Router\Routes;
use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Schema\InvalidSchema;
use EugeneErg\Sync\Sync;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use ReflectionClass;
use ReflectionException;
use ReflectionMethod;

/**
 * The services an application asks its container for by itself, and what is wrong with the classes of its addresses and
 * of sync. It loads them all, so it is for the check only.
 *
 * @internal
 */
final readonly class Asked
{
    /** @var list<class-string> */
    public array $classes;

    /** @var list<Problem> */
    public array $problems;

    public function __construct(ModuleMap $map, Routes $routes)
    {
        $classes = $problems = [];

        foreach ($map->modules() as $module) {
            $classes = [...$classes, ...array_values($module->shares())];
        }

        foreach ($routes->all as $route) {
            $classes[] = ResponseFactoryInterface::class;
            $wrong = (new Routes($route))->problems();

            if ($wrong === []) {
                $classes = [...$classes, $route->handler, ...(\is_string($route->access) ? [$route->access] : [])];
            }

            foreach ($wrong as $problem) {
                $problems[] = new Problem(Routes::class, $problem);
            }
        }

        foreach ($map->syncs as $class) {
            if (class_exists($class) && !self::isForSync($class)) {
                $problems[] = new Problem($class, 'It is given to sync, but has no public method with #[Read], #[Lookup], #[ListOf] or #[Command].');
            }
        }

        if ($map->syncs !== []) {
            $classes = [...$classes, Accounts::class, ResponseFactoryInterface::class, StreamFactoryInterface::class, ...$map->syncs];

            try {
                if (Compiler::compile($map->syncs)->commands !== []) { // without them a repeated command would be done twice
                    $classes = [...$classes, UnitOfWork::class, Journal::class];
                }
            } catch (InvalidSchema $exception) {
                $problems[] = new Problem(Sync::class, $exception->getMessage());
            } catch (ReflectionException) { // there is no such class: the container tells it
            }
        }

        $this->classes = $classes;
        $this->problems = $problems;
    }

    /** @param class-string $class */
    private static function isForSync(string $class): bool
    {
        foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            foreach ([Read::class, Lookup::class, ListOf::class, Command::class] as $attribute) {
                if ($method->getAttributes($attribute) !== []) {
                    return true;
                }
            }
        }

        return false;
    }
}
