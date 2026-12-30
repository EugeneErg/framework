<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Sync;

use EugeneErg\Framework\Database\Row;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Source\Rows;
use EugeneErg\Sync\Contracts\Marks;
use EugeneErg\Sync\Reading\Fingerprint;
use JsonException;
use LogicException;
use Override;
use Psr\Clock\ClockInterface;
use stdClass;

/**
 * What the clients have got already, for as long as it was asked to be kept.
 *
 * @internal
 */
final readonly class DatabaseMarks implements Marks
{
    public function __construct(private Connection $connection, private SyncTables $tables, private ClockInterface $clock) {}

    #[Override]
    public function find(string $mark): ?Fingerprint
    {
        $marks = $this->tables->marks;
        $values = $this->connection->fetchOne((new Rows())
            ->from($marks)
            ->where($marks->mark->equals($mark)->and($marks->getDateTime('expires_at')->greater($this->clock->now())))
            ->select(['scope' => $marks->scope, 'root' => $marks->root, 'tail' => $marks->tail, 'records' => $marks->records]));

        if ($values === null) {
            return null;
        }

        $row = new Row($values);
        $kept = json_decode($row->text('records'));
        $records = [];

        foreach (get_object_vars($kept instanceof stdClass ? $kept : throw new LogicException('The column records must hold an object.')) as $id => $hash) {
            // @infection-ignore-all an id is a type and a key with a space between, so it is never a number
            $records[(string) $id] = (new Row(['records' => $hash]))->text('records');
        }

        return new Fingerprint($row->text('scope'), $row->text('root'), $row->text('tail'), $records);
    }

    /** @throws JsonException */
    #[Override]
    public function save(string $mark, Fingerprint $fingerprint, int $seconds): void
    {
        $now = $this->clock->now();
        $values = [
            'scope' => $fingerprint->scope,
            'root' => $fingerprint->root,
            'tail' => $fingerprint->tail,
            'records' => json_encode((object) $fingerprint->records, JSON_THROW_ON_ERROR),
            'expires_at' => $now->setTimestamp($now->getTimestamp() + $seconds),
        ];
        $this->connection->execute((new Rows())->insert($this->tables->marks, ['mark' => $mark, ...$values])->onConflictUpdate(['mark'], $values));
    }

    /** Removes the marks nobody may use any more. */
    public function forget(): int
    {
        $marks = $this->tables->marks;

        return $this->connection->execute((new Rows())->from($marks)->where($marks->getDateTime('expires_at')->lessOrEquals($this->clock->now()))->delete($marks));
    }
}
