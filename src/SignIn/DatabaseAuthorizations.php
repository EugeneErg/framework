<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use DateTimeImmutable;
use EugeneErg\Auths\OAuth\Authorization;
use EugeneErg\Auths\OAuth\AuthorizationRepositoryInterface;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Framework\Database\Row;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Source\Rows;
use Override;

/** @internal */
final readonly class DatabaseAuthorizations implements AuthorizationRepositoryInterface
{
    public function __construct(private Connection $connection, private SignInTables $tables) {}

    #[Override]
    public function add(Authorization $authorization): void
    {
        $this->connection->execute((new Rows())->insert($this->tables->authorizations, [
            'state_hash' => $authorization->stateHash,
            'browser_token_hash' => $authorization->browserTokenHash,
            'type' => $authorization->type->value,
            'action' => $authorization->action->value,
            'started_by' => $authorization->startedBy?->value,
            'redirect_uri' => $authorization->redirectUri,
            'created_at' => $authorization->createdAt,
            'expires_at' => $authorization->expiresAt,
        ]));
    }

    #[Override]
    public function take(string $stateHash, DateTimeImmutable $now): ?Authorization
    {
        $authorizations = $this->tables->authorizations;
        // of many only one removes it, and only that one gets it
        $values = $this->connection->fetchOne((new Rows())
            ->from($authorizations)
            ->where($authorizations->state_hash->equals($stateHash)->and($authorizations->getDateTime('expires_at')->greater($now)))
            ->delete($authorizations)
            ->returning($authorizations->all()));

        if ($values === null) {
            return null;
        }

        $row = new Row($values);
        $startedBy = $row->textOrNull('started_by');

        return new Authorization(
            $stateHash,
            $row->text('browser_token_hash'),
            new ProviderType($row->text('type')),
            new Action($row->text('action')),
            $startedBy === null ? null : new UserId($startedBy),
            $row->text('redirect_uri'),
            $row->moment('created_at'),
            $row->moment('expires_at'),
        );
    }
}
