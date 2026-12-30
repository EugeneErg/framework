<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use Closure;
use DateTimeImmutable;
use EugeneErg\Framework\Database\Row;
use EugeneErg\Preparer\Enum\IsolationLevel;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Preparer\Source\Rows;
use EugeneErg\Preparer\Type\BooleanType;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Uploads\Contracts\Records;
use EugeneErg\Uploads\Upload;
use EugeneErg\Uploads\Waiting;
use Override;

/**
 * What files there are, in the database of the project: a file is kept in a transaction only if the transaction is.
 *
 * @internal
 */
final readonly class DatabaseRecords implements Records
{
    /** A deadlock with others is no reason to fail. */
    private const int ATTEMPTS = 5;

    public function __construct(private Connection $connection, private UploadTable $table) {}

    #[Override]
    public function add(Upload $upload): bool
    {
        return $this->whole(fn(): int => $this->connection->execute((new Rows())
            ->insert($this->table->uploads, ['id' => $upload->id, 'owner' => $upload->owner, 'length' => $upload->length, 'metadata' => $upload->metadata, ...self::changing($upload)])
            ->onConflictDoNothing())) === 1;
    }

    #[Override]
    public function byId(string $id): ?Upload
    {
        return $this->one($this->selected(new Rows(), $this->table->uploads->id->equals($id)));
    }

    #[Override]
    public function byName(string $owner, string $name): ?Upload
    {
        return $this->one($this->selected(new Rows(), $this->table->uploads->place->equals(self::place($owner, $name))));
    }

    #[Override]
    public function change(string $id, Closure $change): ?Upload
    {
        return $this->whole(function () use ($id, $change): ?Upload {
            $uploads = $this->table->uploads;
            $isThis = $uploads->id->equals($id);
            $upload = $this->one($this->selected(new Rows(), $isThis, isLocked: true));
            $changed = $upload === null ? null : $change($upload);

            if ($changed !== null) {
                $this->connection->execute((new Rows())->from($uploads)->where($isThis)->update($uploads, self::changing($changed)));
            } elseif ($upload !== null) {
                $this->connection->execute((new Rows())->from($uploads)->where($isThis)->delete($uploads));
            }

            return $changed;
        });
    }

    #[Override]
    public function waiting(string $owner): Waiting
    {
        $uploads = $this->table->uploads;
        $lengths = [];

        foreach ($this->connection->fetchAll((new Rows())
            ->from($uploads)
            ->where($uploads->owner->equals($owner)->and($uploads->expires_at->isNull()->not()))
            ->select(['owner' => $uploads->owner, 'length' => $uploads->length])) as $values) {
            $row = new Row($values);

            if ($row->text('owner') === $owner) { // MySQL thinks that Anna is anna
                $lengths[] = $row->integer('length');
            }
        }

        return new Waiting(\count($lengths), array_sum($lengths));
    }

    #[Override]
    public function expired(DateTimeImmutable $at, int $limit): array
    {
        $uploads = $this->table->uploads;

        return array_map(static fn(array $values): string => (new Row($values))->text('id'), $this->connection->fetchAll((new Rows(limit: $limit))
            ->from($uploads)
            ->where($uploads->getDateTime('expires_at')->lessOrEquals($at))
            ->orderBy($uploads->expires_at)
            ->select(['id' => $uploads->id])));
    }

    /** @return array{name: string, place: string, received: int, expires_at: ?DateTimeImmutable} */
    private static function changing(Upload $upload): array
    {
        return ['name' => $upload->name, 'place' => self::place($upload->owner, $upload->name), 'received' => $upload->offset, 'expires_at' => $upload->expiresAt];
    }

    private static function place(string $owner, string $name): string
    {
        return hash('sha256', "{$name}\0{$owner}"); // there is no such character in a name
    }

    private function selected(Rows $rows, BooleanType $which, bool $isLocked = false): SelectQuery
    {
        $uploads = $this->table->uploads;
        $rows = $rows->from($uploads)->where($which);

        return ($isLocked ? $rows->lock() : $rows)->select([
            'id' => $uploads->id,
            'owner' => $uploads->owner,
            'name' => $uploads->name,
            'length' => $uploads->length,
            'received' => $uploads->received,
            'metadata' => $uploads->metadata,
            'expires_at' => $uploads->expires_at,
        ]);
    }

    private function one(SelectQuery $query): ?Upload
    {
        $values = $this->connection->fetchOne($query);

        if ($values === null) {
            return null;
        }

        $row = new Row($values);

        return new Upload($row->text('id'), $row->text('owner'), $row->text('name'), $row->integer('length'), $row->integer('received'), $row->text('metadata'), $row->momentOrNull('expires_at')); // @phpstan-ignore argument.type (what has come is never less than nothing)
    }

    /**
     * Alone it is a transaction of its own, repeated after a deadlock. In a transaction of the project only that can be
     * repeated, by who has begun it.
     *
     * @template T
     *
     * @param Closure(): T $work
     *
     * @return T
     */
    private function whole(Closure $work): mixed
    {
        return $this->connection->inTransaction()
            ? $work()
            : $this->connection->transaction(static fn(): mixed => $work(), IsolationLevel::ReadCommitted, attempts: self::ATTEMPTS);
    }
}
