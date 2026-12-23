<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use Override;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * @internal
 */
#[CoversNothing]
final class MySqlAtOnceTest extends AtOnceCase
{
    #[Override]
    protected function driver(): Driver
    {
        return Driver::MySql;
    }
}
