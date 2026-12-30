<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use Closure;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\Sync\Attributes\Needs;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tells where a module takes from another what that one does not share, or does not say that it uses it.
 *
 * @internal
 */
final readonly class Borders
{
    public function __construct(private ModuleMap $map) {}

    /**
     * @param array<string, list<string>> $needs who takes what
     *
     * @return list<Problem>
     */
    public function problems(array $needs): array
    {
        $problems = $this->circles();

        foreach ($this->map->modules() as $module) {
            foreach ($module->shares() as $class) {
                // what it only offers, another may have bound: that one shares it then, or keeps it for itself
                if ($this->map->owner($class) !== $module && !isset($module->offers()[ClassKey::of($class)])) {
                    $problems[] = new Problem($module->class, "It shares {$class}, which is not its own.");
                }
            }

            foreach ($module->bindings() as [$class]) {
                $problems = [...$problems, ...$this->crossing($module, $class, "It tells how to make {$class}")];
            }

            foreach ($module->offers() as [$class]) {
                $problems = [...$problems, ...($this->map->maker($class) === $module ? $this->crossing($module, $class, "It offers {$class}") : [])];
            }

            foreach ($module->syncs() as $class) {
                $problems = [...$problems, ...$this->crossing($module, $class, "It gives sync {$class}")];

                foreach (class_exists($class) ? (new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) : [] as $method) {
                    foreach ($method->getAttributes(Needs::class) as $attribute) {
                        $right = $attribute->newInstance()->right;
                        $problems = [...$problems, ...$this->crossing($module, $right, "Its {$class}::{$method->name}() needs {$right}")];
                    }
                }
            }

            foreach ($module->works() as $class) {
                $problems = [...$problems, ...$this->crossing($module, $class, "It gives the jobs {$class}")];
            }

            foreach ($module->channels() as $class) {
                $problems = [...$problems, ...$this->crossing($module, $class, "It gives the signals {$class}")];
            }

            foreach ($module->checks() as $class) {
                $problems = [...$problems, ...$this->crossing($module, $class, "It gives health {$class}")];
            }

            foreach ($module->commandClasses() as $class) {
                $problems = [...$problems, ...$this->crossing($module, $class, "It gives the console {$class}")];
            }

            foreach ($module->changes() as $class) {
                $problems = [...$problems, ...$this->crossing($module, $class, "It gives the migrations {$class}")];
            }

            foreach ($module->addresses() as [$method, $path, $handler, $access]) {
                $problems = [...$problems, ...$this->crossing($module, $handler, "Its {$method} {$path} is answered by {$handler}")];

                foreach (Asked::access($access) as $class) {
                    $problems = [...$problems, ...$this->crossing($module, $class, "Its {$method} {$path} is open by {$class}")];
                }
            }
        }

        foreach ($needs as $class => $taken) {
            $module = $this->taker($class);

            foreach ($taken as $service) {
                $problems = [...$problems, ...($module === null ? [] : $this->crossing($module, $service, "Its {$class} takes {$service}"))];
            }
        }

        return $problems;
    }

    /** Whose decision it is what the class takes: of the one who chose an implementation or wrote a closure, else of its owner. */
    private function taker(string $class): ?DefinedModule
    {
        $service = $this->map->given[$class] ?? null;

        return \is_string($service) || $service instanceof Closure ? $this->map->maker($class) : $this->map->owner($class);
    }

    /** @return list<Problem> */
    private function crossing(DefinedModule $module, string $class, string $what): array
    {
        $owner = $this->map->owner($class);

        return match (true) {
            $owner === null, $owner === $module => [],
            !isset($owner->shares()[ClassKey::of($class)]) => [new Problem($module->class, "{$what}, which {$owner->class} does not share.")],
            // a class of a library is known to all: whoever shares it may be replaced by another module
            $owner->holds($class) && !isset($module->used()[ClassKey::of($owner->class)]) => [new Problem($module->class, "{$what} of {$owner->class}, but does not say uses({$owner->class}).")],
            default => [],
        };
    }

    /** @return list<Problem> */
    private function circles(): array
    {
        $problems = [];
        $done = [];

        foreach (array_keys($this->map->modules()) as $key) {
            $this->follow($key, [], $done, $problems);
        }

        return $problems;
    }

    /**
     * @param list<string>          $way
     * @param array<string, string> $done
     * @param list<Problem>         $problems
     */
    private function follow(string $key, array $way, array &$done, array &$problems): void
    {
        $since = array_search($key, $way, true);
        $modules = $this->map->modules();

        if ($since !== false) {
            $names = array_map(static fn(string $key): string => $modules[$key]->class ?? $key, [...\array_slice($way, $since), $key]);
            $problems[] = new Problem($names[0] ?? $key, 'The modules use each other in a circle: ' . implode(' → ', $names) . '.');
        }

        if (isset($done[$key])) {
            return;
        }

        $done[$key] = $key;

        foreach (array_keys(($modules[$key] ?? null)?->used() ?? []) as $used) {
            $this->follow($used, [...$way, $key], $done, $problems);
        }
    }
}
