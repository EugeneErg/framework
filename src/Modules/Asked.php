<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use EugeneErg\AssertConsole\Console;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\Framework\Console\Entry;
use EugeneErg\Framework\HealthCheck;
use EugeneErg\Framework\SignIn\Having;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\InvalidJobs;
use EugeneErg\Jobs\JobMethods;
use EugeneErg\Jobs\Jobs;
use EugeneErg\Migrations\Migration;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Router\Access;
use EugeneErg\Router\Routes;
use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Attributes\ListOf;
use EugeneErg\Sync\Attributes\Lookup;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Files;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\Right;
use EugeneErg\Sync\Contracts\SignalSender;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Schema\InvalidSchema;
use EugeneErg\Sync\Sync;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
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

    public function __construct(ModuleMap $map, Routes $routes, ContainerInterface $services)
    {
        $classes = $problems = [];

        foreach ($map->modules() as $module) {
            $classes = [...$classes, ...array_values($module->shares())];
        }

        foreach ($routes->all as $route) {
            array_push($classes, ResponseFactoryInterface::class, StreamFactoryInterface::class);
            $wrong = (new Routes($route))->problems();

            if ($wrong === []) {
                $classes = [...$classes, $route->handler, ...self::access($route->access)];
            }

            foreach ($wrong as $problem) {
                $problems[] = new Problem(Routes::class, $problem);
            }

            if ($route->access instanceof Having) {
                foreach ([[$route->access->right, Right::class], [$route->access->by, Access::class]] as [$class, $needed]) {
                    if (class_exists($class) && !is_a($class, $needed, true)) {
                        $problems[] = new Problem(Routes::class, "{$route->method} {$route->path}: {$class} is no {$needed}.");
                    }
                }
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
                $schema = Compiler::compile($map->syncs);
                $classes = [...$classes, ...$schema->rights()];

                foreach ($schema->commands as $command) { // without them a repeated command would be done twice
                    $classes = [...$classes, UnitOfWork::class, Journal::class, ...($command->files === [] ? [] : [Files::class])];
                }
            } catch (InvalidSchema $exception) {
                $problems[] = new Problem(Sync::class, $exception->getMessage());
            } catch (ReflectionException) { // there is no such class: the container tells it
            }
        }

        if ($map->jobs !== []) {
            array_push($classes, Jobs::class, Store::class, LoggerInterface::class, ...$map->jobs);

            try {
                foreach ($map->jobs as $class) {
                    if (JobMethods::of([$class])->in() === []) {
                        $problems[] = new Problem($class, 'It is given to the jobs, but has no public method with #[Job].');
                    }
                }

                JobMethods::of($map->jobs);
            } catch (InvalidJobs $exception) {
                $problems[] = new Problem(Jobs::class, $exception->getMessage());
            } catch (ReflectionException) { // there is no such class: the container tells it
            }
        }

        foreach ($map->channels as $class) {
            $classes[] = $class;

            if (class_exists($class) && !is_a($class, SignalSender::class, true)) {
                $problems[] = new Problem($class, 'It is given to the signals, but is no ' . SignalSender::class . '.');
            }
        }

        foreach ($map->checks as $class) {
            $classes[] = $class;

            if (class_exists($class) && !is_a($class, HealthCheck::class, true)) {
                $problems[] = new Problem($class, 'It is given to health, but is no ' . HealthCheck::class . '.');
            }
        }

        foreach ($map->commands as $class) {
            if ((new Console($services, [$class]))->problems() === []) {
                $classes[] = $class;
            }
        }

        foreach ((new Console($services, Entry::commands($map)))->problems() as $problem) {
            $problems[] = new Problem(Console::class, $problem);
        }

        foreach ($map->migrations as $class) {
            array_push($classes, Connection::class, ClockInterface::class, $class);

            if (class_exists($class) && !is_a($class, Migration::class, true)) {
                $problems[] = new Problem($class, 'It is given to the migrations, but is no ' . Migration::class . '.');
            }
        }

        $this->classes = $classes;
        $this->problems = $problems;
    }

    /**
     * @param Access|class-string<Access> $access
     *
     * @return list<class-string> what the container has to make for it
     */
    public static function access(Access|string $access): array
    {
        return match (true) {
            \is_string($access) => [$access],
            $access instanceof Having => [$access->by, $access->right],
            default => [],
        };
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
