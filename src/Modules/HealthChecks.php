<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use EugeneErg\AssertContainer\Container;
use EugeneErg\Framework\HealthCheck;
use Psr\Container\ContainerExceptionInterface;
use Throwable;

/**
 * All the checks of the modules. Each is made when it is asked, for one that cannot be made is a finding too: there may be
 * no connection to give it.
 *
 * @internal
 */
final class HealthChecks
{
    private Container $services;

    public function __construct(private readonly ModuleMap $map)
    {
        $this->services = new Container();
    }

    /** The services are made with this object among them, so they come after it. */
    public function takeFrom(Container $services): void
    {
        $this->services = $services;
    }

    /** @return list<Finding> of the checks that have something to tell */
    public function findings(): array
    {
        $findings = [];

        foreach ([...$this->map->checks, ...($this->map->migrations === [] ? [] : [MigrationsHealth::class])] as $class) {
            try {
                $warning = $this->made($class)->check();

                if ($warning !== null) {
                    $findings[] = new Finding($class, $warning);
                }
            } catch (Throwable $exception) {
                $findings[] = new Finding($class, $exception->getMessage(), $exception);
            }
        }

        return $findings;
    }

    /**
     * @param class-string<HealthCheck> $class
     *
     * @throws ContainerExceptionInterface
     */
    private function made(string $class): HealthCheck
    {
        return $class === MigrationsHealth::class ? new MigrationsHealth($this->map->migrator($this->services)) : $this->services->get($class);
    }
}
