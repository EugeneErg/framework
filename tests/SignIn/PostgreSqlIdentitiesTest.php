<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Auths\Identity\IdentityRepositoryInterface;
use EugeneErg\Auths\Testing\IdentityPromises;
use EugeneErg\Framework\SignIn\DatabaseIdentities;
use EugeneErg\Framework\Tests\Sync\Driver;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlIdentitiesTest extends StorageCase
{
    use IdentityPromises;

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }

    #[Override]
    protected function identities(): IdentityRepositoryInterface
    {
        return new DatabaseIdentities($this->database->connection, $this->tables);
    }
}
