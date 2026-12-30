<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use EugeneErg\Framework\HealthCheck;
use EugeneErg\Migrations\Migrator;
use EugeneErg\Migrations\State;
use Override;
use RuntimeException;

/**
 * The code is written for the tables that the migrations make.
 *
 * @internal
 */
final readonly class MigrationsHealth implements HealthCheck
{
    public function __construct(private Migrator $migrator) {}

    #[Override]
    public function check(): null
    {
        foreach ($this->migrator->status() as $status) {
            if ($status->state === State::Waiting || $status->state === State::Interrupted) {
                throw new RuntimeException("{$status->name} is not done: php console migrate:status.");
            }
        }

        return null;
    }
}
