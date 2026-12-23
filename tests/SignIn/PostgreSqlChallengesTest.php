<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Auths\Otp\ChallengeRepositoryInterface;
use EugeneErg\Auths\Testing\ChallengePromises;
use EugeneErg\Framework\SignIn\DatabaseChallenges;
use EugeneErg\Framework\Tests\Sync\Driver;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlChallengesTest extends StorageCase
{
    use ChallengePromises;

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }

    #[Override]
    protected function challenges(): ChallengeRepositoryInterface
    {
        return new DatabaseChallenges($this->database->connection, $this->tables, $this->limits);
    }
}
