<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use EugeneErg\Router\Access;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * What a module tells about itself:
 *
 *     $module->uses(SharedModule::class);
 *     $module->settings(CatalogSettings::class);
 *     $module->bind(CategoryRepository::class, CategoriesInDatabase::class);
 *     $module->share(CategoryNames::class);
 *     $module->sync(Categories::class);
 *     $module->route('GET', '/health', Health::class, new ForEveryone());
 */
interface Definition
{
    /** @param class-string<Module> ...$modules those whose shared services this one takes */
    public function uses(string ...$modules): void;

    /**
     * How a service is made, when its constructor alone does not tell it.
     *
     * @param class-string                          $class
     * @param array<array-key, mixed>|object|string $service what the container takes: the class that stands for this one,
     *                                                       the data of the constructor, a closure or an object
     */
    public function bind(string $class, array|object|string $service): void;

    /** @param class-string ...$classes the services other modules may take; any other is seen here only */
    public function share(string ...$classes): void;

    /** @param class-string ...$classes made of the variables of the environment */
    public function settings(string ...$classes): void;

    /** @param class-string ...$classes whose methods give data to the front and do its commands, by the attributes of sync */
    public function sync(string ...$classes): void;

    /**
     * An address of its own, for what does not go through sync: a webhook, a file, the check of health.
     *
     * @param string                                $path    "/files/{name}"
     * @param class-string<RequestHandlerInterface> $handler
     * @param Access|class-string<Access>           $access  who may open it; new ForEveryone() says aloud that all may
     */
    public function route(string $method, string $path, string $handler, Access|string $access): void;
}
