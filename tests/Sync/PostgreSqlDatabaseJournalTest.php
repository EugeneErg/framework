<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use EugeneErg\Framework\Sync\DatabaseWork;
use Override;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class PostgreSqlDatabaseJournalTest extends DatabaseJournalCase
{
    public function testAnInterferedWorkBeginsAgainAndThenFails(): void
    {
        $other = new Database(Driver::PostgreSql);
        $times = 0;
        $work = function () use ($other, &$times): int {
            self::assertSame(['repeatable read'], $this->database->values('SHOW transaction_isolation'));
            $this->database->pdo->query('SELECT title FROM counters WHERE id = 1');

            if (++$times < 3) {
                $other->pdo->exec('UPDATE counters SET revision = revision + 1 WHERE id = 1');
            }

            $this->database->pdo->exec("UPDATE counters SET title = 'mine' WHERE id = 1");

            return $times;
        };

        self::assertSame(3, $this->work()->atomic($work));

        $times = 0;
        $this->expectException(PDOException::class);
        (new DatabaseWork($this->database->connection, attempts: 2))->atomic($work);
    }

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }
}
