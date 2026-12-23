<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use DateTimeImmutable;
use DomainException;
use EugeneErg\Framework\Sync\DatabaseJournal;
use EugeneErg\Framework\Sync\DatabaseWork;
use EugeneErg\Preparer\Exception\QueryException;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Sync\Commands\CommandId;
use EugeneErg\Sync\Commands\Entry;
use EugeneErg\Sync\Commands\TempId;
use EugeneErg\Sync\Contracts\UnitOfWork;
use EugeneErg\Sync\Testing\JournalPromises;
use LogicException;
use Override;
use PHPUnit\Framework\TestCase;
use Throwable;

/**
 * @internal
 */
abstract class DatabaseJournalCase extends TestCase
{
    use JournalPromises;

    protected Database $database;
    private Watch $watch;

    #[Override]
    protected function setUp(): void
    {
        $this->database = new Database($this->driver());
        $this->database->reset();
        $this->watch = new Watch();
    }

    abstract protected function driver(): Driver;

    final public function testNothingIsWrittenInASnapshot(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/read.only transaction/i');
        $this->work()->snapshot(fn() => $this->write('one'));
    }

    final public function testASnapshotDoesNotSeeWhatOthersDoMeanwhile(): void
    {
        $this->write('one');
        $other = new Database($this->driver());
        $seen = $this->work()->snapshot(function () use ($other): array {
            $before = $this->written();
            $other->connection->execute((new InsertQuery($other->lines))->set(['line' => 'two']));

            return [$before, $this->written()];
        });

        self::assertSame([['one'], ['one']], $seen);
        self::assertSame(['one', 'two'], $this->written());
    }

    final public function testAFailureOfAPartIsThrownOnAndUndone(): void
    {
        $told = $this->work()->atomic(function (): string {
            $this->write('before');

            try {
                $this->work()->attempt(function (): never {
                    $this->write('inside');

                    throw new DomainException('stop');
                });
            } catch (DomainException $exception) {
                return $exception->getMessage();
            }
        });

        self::assertSame('stop', $told);
        self::assertSame(['before'], $this->written());
    }

    final public function testIdsOfTheGreatestLength(): void
    {
        [$account, $client, $tempId] = [str_repeat('я', 255), str_repeat('c', 64), str_repeat('t', 255)];
        $this->finish(new CommandId($account, $client, 1), 'one');
        $this->journal()->remember($account, $client, new TempId('book', $tempId, '5'));
        self::assertSame('5', $this->journal()->tempId($account, $client, $tempId)?->realId);

        $tooLong = [
            fn() => $this->journal()->begin(new CommandId("{$account}я", $client, 2)),
            fn() => $this->journal()->begin(new CommandId($account, "{$client}c", 2)),
            fn() => $this->journal()->remember("{$account}я", $client, new TempId('book', 'tmp', null)),
            fn() => $this->journal()->remember($account, "{$client}c", new TempId('book', 'tmp', null)),
            fn() => $this->journal()->remember($account, $client, new TempId('book', "{$tempId}t", null)),
        ];
        $refused = 0;

        foreach ($tooLong as $write) {
            try {
                $write();
            } catch (QueryException) { // never cut in silence: two ids would become one
                ++$refused;
            }
        }

        self::assertSame(5, $refused);
    }

    final public function testIdsAreToldApartToTheLetter(): void
    {
        foreach (['anna', 'Anna', 'änna', 'anna '] as $number => $account) {
            $id = new CommandId($account, 'phone', 1);
            self::assertNull($this->journal()->begin($id));
            $this->journal()->finish($id, new Entry('hash', "{$number}"));
            $this->journal()->remember($account, 'phone', new TempId('book', 'tmp_1', "{$number}"));
        }

        self::assertSame('1', $this->journal()->find(new CommandId('Anna', 'phone', 1))?->content);
        self::assertSame('3', $this->journal()->tempId('anna ', 'phone', 'tmp_1')?->realId);
    }

    final public function testALongAnswerIsKeptWhole(): void
    {
        $content = str_repeat('текст 🙂', 20_000);
        $id = new CommandId('anna', 'phone', 1);
        $this->journal()->begin($id);
        $this->journal()->finish($id, new Entry('hash', $content));
        self::assertSame($content, $this->journal()->find($id)?->content);
    }

    final public function testACommandIsFinishedOnlyAfterItIsBegun(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The command 5 was finished, but never begun.');
        $this->journal()->finish(new CommandId('anna', 'phone', 5), new Entry('hash', '{}'));
    }

    final public function testACommandBegunMustBeFinished(): void
    {
        $id = new CommandId('anna', 'phone', 5);
        self::assertNull($this->journal()->begin($id));
        self::assertSame([], $this->finished(0));
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The command 5 was begun and never finished.');
        $this->journal()->begin($id);
    }

    final public function testForgetsOnlyWhatIsOld(): void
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
    final public function testAFailureAfterTheEndOfAPartStays(): void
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
