<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Framework\SignIn\DatabaseSessions;
use EugeneErg\Framework\SignIn\SessionTable;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Sessions\SessionRepository;
use EugeneErg\Sessions\Testing\SessionRepositoryPromises;
use DateTimeImmutable;
use EugeneErg\Preparer\Exception\QueryException;
use EugeneErg\Sessions\Session;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlSessionsTest extends StorageCase
{
    use SessionRepositoryPromises;

    #[TestWith([64, 255, true])]
    #[TestWith([65, 255, false])]
    #[TestWith([64, 256, false])]
    public function testHowLongTheNamesMayBe(int $id, int $owner, bool $isKept): void
    {
        $repository = $this->repository();
        $now = new DateTimeImmutable('2026-01-01');

        if (!$isKept) {
            $this->expectException(QueryException::class);
        }

        $repository->add(new Session(str_repeat('a', $id), str_repeat('b', $owner), null, $now, $now, $now));
        self::assertCount(1, $repository->ofOwner(str_repeat('b', $owner)));
    }

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }

    #[Override]
    protected function repository(): SessionRepository
    {
        $table = new SessionTable();

        foreach ($table->create() as $statement) {
            $this->database->connection->execute($statement);
        }

        return new DatabaseSessions($this->database->connection, $table);
    }
}
