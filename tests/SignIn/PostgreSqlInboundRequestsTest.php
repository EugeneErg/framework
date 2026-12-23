<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Auths\Inbound\InboundRequestRepositoryInterface;
use EugeneErg\Auths\Testing\InboundRequestPromises;
use EugeneErg\Framework\SignIn\DatabaseInboundRequests;
use EugeneErg\Framework\Tests\Sync\Driver;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlInboundRequestsTest extends StorageCase
{
    use InboundRequestPromises;

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }

    #[Override]
    protected function requests(): InboundRequestRepositoryInterface
    {
        return new DatabaseInboundRequests($this->database->connection, $this->tables);
    }
}
