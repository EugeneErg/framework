<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use Override;
use PDOException;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class MySqlDatabaseJournalTest extends DatabaseJournalCase
{
    /** What was read is locked, so the other waits, and does not change it unseen. */
    public function testNobodyChangesWhatAWorkHasRead(): void
    {
        $other = new Database(Driver::MySql);
        $other->pdo->exec('SET innodb_lock_wait_timeout = 1');
        $this->expectException(PDOException::class);
        $this->expectExceptionMessage('Lock wait timeout exceeded');
        $this->work()->atomic(function () use ($other): void {
            $this->database->values('SELECT title FROM counters WHERE id = 1');
            $other->pdo->exec('UPDATE counters SET revision = revision + 1 WHERE id = 1');
        });
    }

    /** The database undoes the whole work then, so there is no part to undo: the failure must be told as it was. */
    public function testADeadlockInAPartIsNotHidden(): void
    {
        $times = 0;
        $part = function () use (&$times): int {
            if (++$times === 1) {
                $this->database->pdo->exec('ROLLBACK');
                $deadlock = new PDOException('Deadlock found');
                $deadlock->errorInfo = ['40001', 1213, 'Deadlock found'];

                throw $deadlock;
            }

            return $times;
        };
        $result = $this->work()->atomic(fn(): int => $this->work()->attempt($part));

        self::assertSame(2, $result);
    }

    #[Override]
    protected function driver(): Driver
    {
        return Driver::MySql;
    }
}
