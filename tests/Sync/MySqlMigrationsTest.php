<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class MySqlMigrationsTest extends MigrationsCase
{
    #[Override]
    protected function driver(): Driver
    {
        return Driver::MySql;
    }
}
