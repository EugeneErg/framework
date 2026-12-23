<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Auths\OAuth\AuthorizationRepositoryInterface;
use EugeneErg\Auths\Testing\AuthorizationPromises;
use EugeneErg\Framework\SignIn\DatabaseAuthorizations;
use EugeneErg\Framework\Tests\Sync\Driver;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlAuthorizationsTest extends StorageCase
{
    use AuthorizationPromises;

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }

    #[Override]
    protected function authorizations(): AuthorizationRepositoryInterface
    {
        return new DatabaseAuthorizations($this->database->connection, $this->tables);
    }
}
