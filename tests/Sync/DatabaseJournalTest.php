<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use DateTimeImmutable;
use DomainException;
use EugeneErg\Framework\Sync\DatabaseJournal;
use EugeneErg\Framework\Sync\DatabaseWork;
use EugeneErg\Preparer\Database\QueryException;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Sync\Commands\CommandId;
use EugeneErg\Sync\Commands\Entry;
use EugeneErg\Sync\Commands\TempId;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Testing\JournalPromises;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use Throwable;
use PDOException;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework\Sync')]
final class DatabaseJournalTest extends TestCase
{
    use JournalPromises;

    private Database $database;
    private Watch $watch;

    #[Override]
    protected function setUp(): void
    {
        $this->database = new Database();
        $this->database->reset();
        $this->watch = new Watch();
    }

    public function testNothingIsWrittenInASnapshot(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('read-only transaction');
        $this->work()->snapshot(fn() => $this->write('one'));
    }

    public function testASnapshotDoesNotSeeWhatOthersDoMeanwhile(): void
    {
        $this->write('one');
        $other = new Database();
        $seen = $this->work()->snapshot(function () use ($other): array {
            $before = $this->written();
            $other->connection->execute((new InsertQuery($other->lines))->set(['line' => 'two']));

            return [$before, $this->written()];
        });

        self::assertSame([['one'], ['one']], $seen);
        self::assertSame(['one', 'two'], $this->written());
    }

    public function testAnInterferedWorkBeginsAgainAndThenFails(): void
    {
        $other = new Database();
        $times = 0;
        $work = function () use ($other, &$times): int {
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

    public function testACommandIsFinishedOnlyAfterItIsBegun(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The command 5 was finished, but never begun.');
        $this->journal()->finish(new CommandId('anna', 'phone', 5), new Entry('hash', '{}'));
    }

    public function testACommandBegunMustBeFinished(): void
    {
        $id = new CommandId('anna', 'phone', 5);
        self::assertNull($this->journal()->begin($id));
        self::assertSame([], $this->finished(0));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The command 5 was begun and never finished.');
        $this->journal()->begin($id);
    }

    public function testForgetsOnlyWhatIsOld(): void
    {
        $this->watch->time = new DateTimeImmutable('2026-01-01 12:00:00+00');
        $this->finish(new CommandId('anna', 'phone', 1), 'old');
        $this->journal()->remember('anna', 'phone', new TempId('book', 'tmp_1', '5'));
        $this->watch->time = new DateTimeImmutable('2026-01-01 12:00:01+00');
        $this->finish(new CommandId('anna', 'phone', 2), 'fresh');
        $this->journal()->remember('anna', 'phone', new TempId('book', 'tmp_2', '6'));

        self::assertSame(2, $this->journal()->forget($this->watch->time));
        self::assertSame([2 => 'fresh'], $this->finished(0));
        self::assertNull($this->journal()->tempId('anna', 'phone', 'tmp_1'));
        self::assertNotNull($this->journal()->tempId('anna', 'phone', 'tmp_2'));
    }

    /** @throws Throwable */
    public function testAFailureAfterTheEndOfAPartStays(): void
    {
        try {
            $this->work()->atomic(function (): never {
                $this->work()->attempt(fn() => $this->write('inside'));

                throw new DomainException('stop');
            });
        } catch (DomainException) {
            self::assertSame([], $this->written());
        }
    }

    #[Override]
    protected function work(): UnitOfWork
    {
        return new DatabaseWork($this->database->connection);
    }

    #[Override]
    protected function journal(): DatabaseJournal
    {
        return new DatabaseJournal($this->database->connection, $this->database->tables, $this->watch);
    }

    #[Override]
    protected function write(string $text): void
    {
        $this->database->connection->execute((new InsertQuery($this->database->lines))->set(['line' => $text]));
    }

    #[Override]
    protected function written(): array
    {
        $lines = $this->database->lines;
        $rows = $this->database->connection->fetchAll((new SelectQuery())->from($lines)->orderBy($lines->getInteger('id'))->select(['line' => $lines->getString('line')]));

        return array_values(array_filter(array_column($rows, 'line'), is_string(...)));
    }
}
