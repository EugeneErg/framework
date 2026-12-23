<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use DateTimeImmutable;
use EugeneErg\Framework\Database\Row;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Query\DeleteQuery;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Preparer\Query\UpdateQuery;
use EugeneErg\Preparer\Type\BooleanType;
use EugeneErg\Sessions\Session;
use EugeneErg\Sessions\SessionRepository;
use Override;

final readonly class DatabaseSessions implements SessionRepository
{
    public function __construct(private Connection $connection, private SessionTable $table) {}

    #[Override]
    public function add(Session $session): void
    {
        $this->connection->execute((new InsertQuery($this->table->sessions))->set([
            'id' => $session->id,
            'owner' => $session->owner,
            'origin' => $session->origin,
            'started_at' => $session->startedAt,
            'seen_at' => $session->seenAt,
            'expires_at' => $session->expiresAt,
        ]));
    }

    #[Override]
    public function find(string $id): ?Session
    {
        return $this->all($this->table->sessions->id->equals($id))[0] ?? null;
    }

    #[Override]
    public function ofOwner(string $owner): array
    {
        return $this->all($this->table->sessions->owner->equals($owner));
    }

    #[Override]
    public function prolong(string $id, DateTimeImmutable $seenAt, DateTimeImmutable $expiresAt): void
    {
        $this->connection->execute((new UpdateQuery($this->table->sessions))
            ->set(['seen_at' => $seenAt, 'expires_at' => $expiresAt])
            ->where($this->table->sessions->id->equals($id)));
    }

    #[Override]
    public function remove(string $owner, string $id): bool
    {
        return $this->delete($this->table->sessions->owner->equals($owner)->and($this->table->sessions->id->equals($id))) === 1;
    }

    #[Override]
    public function removeOfOwner(string $owner, ?string $except): int
    {
        $isOfOwner = $this->table->sessions->owner->equals($owner);

        return $this->delete($except === null ? $isOfOwner : $isOfOwner->and($this->table->sessions->id->notEquals($except)));
    }

    #[Override]
    public function removeExpired(DateTimeImmutable $now): int
    {
        return $this->delete($this->table->sessions->getDateTime('expires_at')->lessOrEquals($now));
    }

    private function delete(BooleanType $which): int
    {
        return $this->connection->execute((new DeleteQuery($this->table->sessions))->where($which));
    }

    /** @return list<Session> */
    private function all(BooleanType $which): array
    {
        $rows = $this->connection->fetchAll((new SelectQuery())->from($this->table->sessions)->where($which)->select($this->table->sessions->all()));

        return array_map(static function (array $values): Session {
            $row = new Row($values);

            return new Session($row->text('id'), $row->text('owner'), $row->textOrNull('origin'), $row->moment('started_at'), $row->moment('seen_at'), $row->moment('expires_at'));
        }, $rows);
    }
}
