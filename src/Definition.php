<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use EugeneErg\Migrations\Migration;
use EugeneErg\Router\Access;
use EugeneErg\Router\RouteGroup;
use EugeneErg\Sync\Contracts\SignalSender;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * What a module tells about itself. The framework gives it, and you only call it: new methods come in any version.
 *
 *     $module->uses(SharedModule::class);
 *     $module->settings(CatalogSettings::class);
 *     $module->bind(CategoryRepository::class, CategoriesInDatabase::class);
 *     $module->share(CategoryNames::class);
 *     $module->sync(Categories::class);
 *     $module->jobs(Mail::class);
 *     $module->routes(SignedIn::class, new UserRoutes());
 *     $module->route('GET', '/rates', ShowRates::class, new ForEveryone());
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

    /**
     * How a service is made when no module binds it: for a module that others may take as it is, or with a part of
     * their own.
     *
     * @param class-string                          $class
     * @param array<array-key, mixed>|object|string $service     as in bind()
     * @param class-string                          ...$settings as in settings(), needed by nobody but this service: when a
     *                                                           module binds one of its own, their variables may be absent
     */
    public function offer(string $class, array|object|string $service, string ...$settings): void;

    /** @param class-string ...$classes the services other modules may take; any other is seen here only */
    public function share(string ...$classes): void;

    /** @param class-string ...$classes made of the variables of the environment */
    public function settings(string ...$classes): void;

    /** @param class-string ...$classes whose methods give data to the front and do its commands, by the attributes of sync */
    public function sync(string ...$classes): void;

    /** @param class-string ...$classes whose methods do the work of the background, with #[Job] of jobs */
    public function jobs(string ...$classes): void;

    /**
     * By what the clients are told that something has changed. All that are named here are told, by Signals::changed()
     * and by the commands of sync.
     *
     * @param class-string<SignalSender> ...$channels
     */
    public function signals(string ...$channels): void;

    /**
     * An address of its own, for what does not go through sync: a webhook, a file, a page.
     *
     * @param string                                $path    "/files/{name}"
     * @param class-string<RequestHandlerInterface> $handler
     * @param Access|class-string<Access>           $access  who may open it; new ForEveryone() says aloud that all may
     */
    public function route(string $method, string $path, string $handler, Access|string $access): void;

    /**
     * Addresses for the same people, in a file of their own: for guests, for users, for administrators.
     *
     * @param Access|class-string<Access> $access who may open them, all of them
     */
    public function routes(Access|string $access, RouteGroup $group): void;

    /**
     * What tells whether the module works now: its database, a service of others. Those who watch the site ask it by
     * HealthModule.
     *
     * @param class-string<HealthCheck> ...$checks
     */
    public function health(string ...$checks): void;

    /** @param class-string ...$commands of the console, with #[Command] of assert-console */
    public function commands(string ...$commands): void;

    /**
     * The changes of the database, in the order they are to be done. Those of the modules this one uses are done before.
     *
     * @param class-string<Migration> ...$migrations of eugene-erg/migrations; all of them, the old ones too
     */
    public function migrations(string ...$migrations): void;
}
