<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlDatabaseMarksTest extends DatabaseMarksCase
{
    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }
}
