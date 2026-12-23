<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

/**
 * What a module tells about itself:
 *
 *     $module->uses(SharedModule::class);
 *     $module->settings(CatalogSettings::class);
 *     $module->bind(CategoryRepository::class, CategoriesInDatabase::class);
 *     $module->share(CategoryNames::class);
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
}
