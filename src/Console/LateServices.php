<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertContainer\Container;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Jobs\Work;
use EugeneErg\Framework\Modules\ModuleMap;
use EugeneErg\Jobs\Contracts\Serializer;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\JobMethods;
use EugeneErg\Jobs\Worker;
use EugeneErg\Migrations\Migrator;
use EugeneErg\PreparerPdo\Connection;
use Override;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Makes the services of the application when a command is asked for, and the commands of the framework.
 *
 * @internal
 */
final readonly class LateServices implements ContainerInterface
{
    public function __construct(private App $app, private ModuleMap $map, private Environment $environment) {}

    #[Override]
    public function get(string $id): mixed
    {
        return match ($id) {
            Check::class => new Check($this->app, $this->environment),
            Migrate::class => new Migrate($this->migrator()),
            MigrationStatus::class => new MigrationStatus($this->migrator()),
            AssumeMigrations::class => new AssumeMigrations($this->migrator()),
            SettleMigration::class => new SettleMigration($this->migrator()),
            // made without the environment, for CI has none
            WriteSchema::class => new WriteSchema(new Container($this->map->given), $this->map->syncs),
            Work::class => $this->work(),
            default => $this->app->start($this->environment)->get($id),
        };
    }

    #[Override]
    public function has(string $id): bool
    {
        return $this->app->start($this->environment)->has($id);
    }

    private function work(): Work
    {
        $services = $this->app->start($this->environment);
        $methods = $services->get(JobMethods::class);

        return new Work(new Worker($methods, $services->get(Store::class), $services->get(Serializer::class), $services, $services->get(ClockInterface::class), $services->get(LoggerInterface::class)), $methods);
    }

    private function migrator(): Migrator
    {
        $services = $this->app->start($this->environment);

        return new Migrator($services->get(Connection::class), $services->get(ClockInterface::class), array_map($services->get(...), $this->map->migrations));
    }
}
