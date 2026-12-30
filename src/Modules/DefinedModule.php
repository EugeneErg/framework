<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\HealthCheck;
use EugeneErg\Framework\Module;
use EugeneErg\Migrations\Migration;
use EugeneErg\Router\Access;
use EugeneErg\Router\Group;
use EugeneErg\Router\RouteGroup;
use EugeneErg\Sync\Contracts\SignalSender;
use InvalidArgumentException;
use Override;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * What one module has told about itself.
 *
 * @internal
 */
final class DefinedModule implements Definition
{
    /** @var array<string, class-string<Module>> by the keys of the names, as all the rest here */
    private array $uses = [];

    /** @var list<array{class-string, array<array-key, mixed>|object|string}> */
    private array $bound = [];

    /** @var array<string, array{class-string, array<array-key, mixed>|object|string, array<class-string>}> */
    private array $offered = [];

    /** @var array<string, class-string> */
    private array $shared = [];

    /** @var array<string, class-string> */
    private array $settings = [];

    /** @var array<string, class-string> */
    private array $syncs = [];

    /** @var array<string, class-string> */
    private array $jobs = [];

    /** @var array<string, class-string<SignalSender>> */
    private array $channels = [];

    /** @var array<string, class-string<HealthCheck>> */
    private array $checks = [];

    /** @var list<array{string, string, class-string<RequestHandlerInterface>, Access|class-string<Access>}> */
    private array $routes = [];

    /** @var list<string> */
    private array $wrongGroups = [];

    /** @var array<string, class-string> */
    private array $commands = [];

    /** @var array<string, class-string<Migration>> */
    private array $migrations = [];

    /** @param class-string<Module> $class */
    private function __construct(public readonly string $class) {}

    public static function of(Module $module): self
    {
        $definition = new self($module::class);
        $module->define($definition);

        return $definition;
    }

    #[Override]
    public function uses(string ...$modules): void
    {
        foreach ($modules as $module) {
            $this->uses[ClassKey::of($module)] = $module;
        }
    }

    #[Override]
    public function bind(string $class, array|object|string $service): void
    {
        $this->bound[] = [$class, $service];
    }

    #[Override]
    public function offer(string $class, array|object|string $service, string ...$settings): void
    {
        $this->offered[ClassKey::of($class)] = [$class, $service, $settings];
    }

    #[Override]
    public function share(string ...$classes): void
    {
        foreach ($classes as $class) {
            $this->shared[ClassKey::of($class)] = $class;
        }
    }

    #[Override]
    public function settings(string ...$classes): void
    {
        foreach ($classes as $class) {
            $this->settings[ClassKey::of($class)] = $class;
        }
    }

    #[Override]
    public function sync(string ...$classes): void
    {
        foreach ($classes as $class) {
            $this->syncs[ClassKey::of($class)] = $class;
        }
    }

    #[Override]
    public function jobs(string ...$classes): void
    {
        foreach ($classes as $class) {
            $this->jobs[ClassKey::of($class)] = $class;
        }
    }

    #[Override]
    public function signals(string ...$channels): void
    {
        foreach ($channels as $class) {
            $this->channels[ClassKey::of($class)] = $class;
        }
    }

    #[Override]
    public function route(string $method, string $path, string $handler, Access|string $access): void
    {
        $this->routes[] = [$method, $path, $handler, $access];
    }

    #[Override]
    public function routes(Access|string $access, RouteGroup $group): void
    {
        try {
            foreach (Group::of($access, $group) as $route) {
                $this->routes[] = [$route->method, $route->path, $route->handler, $route->access];
            }
        } catch (InvalidArgumentException $exception) {
            $this->wrongGroups[] = $group::class . ': ' . $exception->getMessage();
        }
    }

    #[Override]
    public function health(string ...$checks): void
    {
        foreach ($checks as $class) {
            $this->checks[ClassKey::of($class)] = $class;
        }
    }

    #[Override]
    public function commands(string ...$commands): void
    {
        foreach ($commands as $class) {
            $this->commands[ClassKey::of($class)] = $class;
        }
    }

    #[Override]
    public function migrations(string ...$migrations): void
    {
        foreach ($migrations as $class) {
            $this->migrations[ClassKey::of($class)] = $class;
        }
    }

    /** @return array<string, class-string<HealthCheck>> */
    public function checks(): array
    {
        return $this->checks;
    }

    /** @return array<string, class-string> */
    public function commandClasses(): array
    {
        return $this->commands;
    }

    /** @return array<string, class-string<Migration>> in the order they are to be done */
    public function changes(): array
    {
        return $this->migrations;
    }

    /** @return array<string, class-string> */
    public function syncs(): array
    {
        return $this->syncs;
    }

    /** @return array<string, class-string> */
    public function works(): array
    {
        return $this->jobs;
    }

    /** @return array<string, class-string<SignalSender>> */
    public function channels(): array
    {
        return $this->channels;
    }

    /** @return list<array{string, string, class-string<RequestHandlerInterface>, Access|class-string<Access>}> */
    public function addresses(): array
    {
        return $this->routes;
    }

    /** @return list<string> what is wrong with the groups that could not be made; the first mistake of each */
    public function wrongGroups(): array
    {
        return $this->wrongGroups;
    }

    /** @return array<string, class-string<Module>> */
    public function used(): array
    {
        return $this->uses;
    }

    /** @return list<array{class-string, array<array-key, mixed>|object|string}> in the order they were told, the repeated too */
    public function bindings(): array
    {
        return $this->bound;
    }

    /** @return array<string, array{class-string, array<array-key, mixed>|object|string, array<class-string>}> the service, how it is made, and its settings, by the keys of the names */
    public function offers(): array
    {
        return $this->offered;
    }

    /** @return array<string, class-string> */
    public function shares(): array
    {
        return $this->shared;
    }

    /** @return array<string, class-string> */
    public function settingsClasses(): array
    {
        return $this->settings;
    }

    /** Whether the class is of the namespace of the module, or of one inside it. */
    public function holds(string $class): bool
    {
        $namespace = $this->namespace();

        return $namespace !== '' && str_starts_with(ClassKey::of($class), $namespace);
    }

    /** With the backslash at the end; empty for a module of no namespace and for an anonymous class, which hold nothing. */
    public function namespace(): string
    {
        $key = str_contains($this->class, '@anonymous') ? '' : ClassKey::of($this->class);

        return substr($key, 0, (int) strrpos("\\{$key}", '\\'));
    }
}
