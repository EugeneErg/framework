<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use EugeneErg\AssertContainer\Problem;
use EugeneErg\Framework\Http\Entry;
use EugeneErg\Router\Route;
use EugeneErg\Router\Routes;
use InvalidArgumentException;

/**
 * The addresses of all the modules, and what is wrong with them. No handler is loaded for it.
 *
 * @internal
 */
final readonly class Addresses
{
    public Routes $routes;

    /** @var list<Problem> */
    public array $problems;

    public function __construct(ModuleMap $map)
    {
        $routes = $problems = [];

        foreach ($map->modules() as $module) {
            foreach ($module->wrongGroups() as $problem) {
                $problems[] = new Problem($module->class, $problem);
            }

            foreach ($module->addresses() as [$method, $path, $handler, $access]) {
                try {
                    $route = new Route($method, $path, $handler, $access);
                    new Routes(...$routes, ...[$route]); // two for the same requests are told here, with the module of the second
                    $routes[] = $route;
                } catch (InvalidArgumentException $exception) {
                    $problems[] = new Problem($module->class, $exception->getMessage());
                }

                if ($map->syncs !== [] && str_starts_with($path, Entry::SYNC)) {
                    $problems[] = new Problem($module->class, "{$method} {$path} is never opened: all under " . Entry::SYNC . ' is of sync.');
                }
            }
        }

        $this->routes = new Routes(...$routes);
        $this->problems = $problems;
    }
}
