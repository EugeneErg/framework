<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use DateTimeImmutable;
use EugeneErg\Auths\Password\AttemptRepositoryInterface;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Query\DeleteQuery;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use Override;

final readonly class DatabaseAttempts implements AttemptRepositoryInterface
{
    public function __construct(private Connection $connection, private SignInTables $tables, private Limits $limits) {}

    #[Override]
    public function add(string $key, int $limit, DateTimeImmutable $since, DateTimeImmutable $now): bool
    {
        $attempts = $this->tables->attempts;
        $count = (new SelectQuery())
            ->from($attempts)
            ->where($attempts->login_hash->equals($key)->and($attempts->getDateTime('created_at')->greater($since)))
        ;

        return $this->limits->add(
            "password {$key}",
            $now,
            $count->select(['count' => $count->count()]),
            $limit,
            (new InsertQuery($attempts))->set(['login_hash' => $key, 'created_at' => $now]),
        );
    }

    #[Override]
    public function clear(string $key): void
    {
        $this->connection->execute((new DeleteQuery($this->tables->attempts))->where($this->tables->attempts->login_hash->equals($key)));
    }
}
