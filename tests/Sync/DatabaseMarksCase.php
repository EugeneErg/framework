<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use DateTimeImmutable;
use EugeneErg\Framework\Sync\DatabaseMarks;
use EugeneErg\Sync\Reading\Fingerprint;
use EugeneErg\Preparer\Exception\QueryException;
use JsonException;
use LogicException;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
abstract class DatabaseMarksCase extends TestCase
{
    abstract protected function driver(): Driver;

    /** @throws JsonException */
    final public function testKeepsAMarkForItsTime(): void
    {
        $database = new Database($this->driver());
        $database->reset();
        $watch = new Watch(new DateTimeImmutable('2026-01-01 12:00:00+03'));
        $marks = new DatabaseMarks($database->connection, $database->tables, $watch);
        $first = new Fingerprint('scope', 'root', 'tail', ['book:1' => 'a', 'edition:x:y' => 'b']);
        $second = new Fingerprint('scope 2', 'root 2', 'tail 2', []);

        self::assertNull($marks->find('m'));
        $marks->save('m', $first, 10);
        $marks->save('n', $second, 5);
        self::assertEquals($first, $marks->find('m'));
        self::assertEquals($second, $marks->find('n'));
        self::assertNull($marks->find('M'));

        $watch->time = $watch->time->modify('+5 seconds');
        self::assertNull($marks->find('n'));
        self::assertEquals($first, $marks->find('m'));
        $marks->save('m', $second, 10);
        self::assertEquals($second, $marks->find('m'));

        self::assertSame(1, $marks->forget());
        $watch->time = $watch->time->modify('+9 seconds');
        self::assertSame(0, $marks->forget());
        self::assertEquals($second, $marks->find('m'));
        $watch->time = $watch->time->modify('+1 second');
        self::assertNull($marks->find('m'));
        self::assertSame(1, $marks->forget());
    }

    final public function testSpoiledMarkIsNoticed(): void
    {
        $database = new Database($this->driver());
        $database->reset();
        $database->pdo->exec("INSERT INTO sync_marks VALUES ('m', 'scope', 'root', 'tail', '[]', '2030-01-01 00:00:00')");
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The column records must hold an object.');
        (new DatabaseMarks($database->connection, $database->tables, new Watch()))->find('m');
    }

    /** @throws JsonException */
    final public function testAMarkOfTheGreatestLength(): void
    {
        $database = new Database($this->driver());
        $database->reset();
        $marks = new DatabaseMarks($database->connection, $database->tables, new Watch());
        $records = array_fill_keys(array_map(static fn(int $id): string => "book:{$id}", range(1, 5000)), str_repeat('a', 32));
        $marks->save(str_repeat('m', 255), new Fingerprint('scope', 'root', 'tail', $records), 60);
        self::assertSame($records, $marks->find(str_repeat('m', 255))?->records);
        self::assertNull($marks->find(str_repeat('M', 255)));

        $this->expectException(QueryException::class);
        $marks->save(str_repeat('m', 256), new Fingerprint('scope', 'root', 'tail', []), 60);
    }
}
