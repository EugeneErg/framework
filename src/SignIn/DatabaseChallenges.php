<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use DateTimeImmutable;
use EugeneErg\Auths\Otp\Challenge;
use EugeneErg\Auths\Otp\ChallengeId;
use EugeneErg\Auths\Otp\ChallengeRepositoryInterface;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Framework\Database\Row;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Preparer\Query\UpdateQuery;
use Override;

final readonly class DatabaseChallenges implements ChallengeRepositoryInterface
{
    public function __construct(private Connection $connection, private SignInTables $tables, private Limits $limits) {}

    #[Override]
    public function add(Challenge $challenge, int $limit, DateTimeImmutable $since): bool
    {
        $challenges = $this->tables->challenges;
        $count = (new SelectQuery())
            ->from($challenges)
            ->where($challenges->type->equals($challenge->type->value)->and(
                $challenges->address->equals($challenge->address->value),
                $challenges->getDateTime('created_at')->greater($since),
            ))
        ;

        return $this->limits->add(
            "code {$challenge->type->value} {$challenge->address->value}",
            $challenge->createdAt,
            $count->select(['count' => $count->count()]),
            $limit,
            (new InsertQuery($challenges))->set([
                'id' => $challenge->id->value,
                'type' => $challenge->type->value,
                'address' => $challenge->address->value,
                'action' => $challenge->action->value,
                'started_by' => $challenge->startedBy?->value,
                'code_hash' => $challenge->codeHash,
                'attempts' => 0,
                'is_consumed' => false,
                'created_at' => $challenge->createdAt,
                'expires_at' => $challenge->expiresAt,
            ]),
        );
    }

    #[Override]
    public function attempt(ChallengeId $id, int $maxAttempts, DateTimeImmutable $now): ?Challenge
    {
        $this->limits->demandNoTransaction();
        $challenges = $this->tables->challenges;
        $attempts = $challenges->getInteger('attempts');
        $isCounted = $this->connection->execute((new UpdateQuery($challenges))
            ->set(['attempts' => $attempts->plus(1)])
            ->where($challenges->id->equals($id->value)->and(
                $challenges->getBoolean('is_consumed')->equals(false),
                $challenges->getDateTime('expires_at')->greater($now),
                $attempts->less($maxAttempts),
            ))) === 1;

        return $isCounted ? $this->find($id) : null;
    }

    #[Override]
    public function consume(ChallengeId $id, DateTimeImmutable $now): bool
    {
        $challenges = $this->tables->challenges;

        return $this->connection->execute((new UpdateQuery($challenges))
            ->set(['is_consumed' => true])
            ->where($challenges->id->equals($id->value)->and($challenges->getBoolean('is_consumed')->equals(false)))) === 1;
    }

    private function find(ChallengeId $id): ?Challenge
    {
        $challenges = $this->tables->challenges;
        $values = $this->connection->fetchOne((new SelectQuery())
            ->from($challenges)
            ->where($challenges->id->equals($id->value))
            ->select($challenges->all()));

        if ($values === null) {
            return null;
        }

        $row = new Row($values);
        $startedBy = $row->textOrNull('started_by');

        return new Challenge(
            $id,
            new ProviderType($row->text('type')),
            new ChannelAddress($row->text('address')),
            new Action($row->text('action')),
            $startedBy === null ? null : new UserId($startedBy),
            $row->text('code_hash'),
            $row->moment('created_at'),
            $row->moment('expires_at'),
        );
    }
}
