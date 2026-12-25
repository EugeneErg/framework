<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Uploads;

use EugeneErg\Framework\Tests\Sync\Driver;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlRecordsTest extends DatabaseRecordsCase
{
    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }
}
