<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use DateTimeImmutable;
use EugeneErg\Auths\Inbound\InboundRequest;
use EugeneErg\Auths\Inbound\InboundRequestRepositoryInterface;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Framework\Database\Row;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Query\DeleteQuery;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Preparer\Query\UpdateQuery;
use EugeneErg\Preparer\Type\BooleanType;
use Override;

final readonly class DatabaseInboundRequests implements InboundRequestRepositoryInterface
{
    public function __construct(private Connection $connection, private SignInTables $tables) {}

    #[Override]
    public function add(InboundRequest $request): void
    {
        $this->connection->execute((new InsertQuery($this->tables->requests))->set([
            'code_hash' => $request->codeHash,
            'browser_token_hash' => $request->browserTokenHash,
            'type' => $request->type->value,
            'action' => $request->action->value,
            'started_by' => $request->startedBy?->value,
            'origin' => $request->origin,
            'approved_by' => $request->approvedBy?->value,
            'created_at' => $request->createdAt,
            'expires_at' => $request->expiresAt,
        ]));
    }

    #[Override]
    public function findByCode(string $codeHash, DateTimeImmutable $now): ?InboundRequest
    {
        return $this->find($this->tables->requests->code_hash->equals($codeHash), $now);
    }

    #[Override]
    public function findByBrowserToken(string $browserTokenHash, DateTimeImmutable $now): ?InboundRequest
    {
        return $this->find($this->tables->requests->browser_token_hash->equals($browserTokenHash), $now);
    }

    #[Override]
    public function approve(string $codeHash, ChannelAddress $approvedBy, DateTimeImmutable $now): bool
    {
        $requests = $this->tables->requests;

        return $this->connection->execute((new UpdateQuery($requests))
            ->set(['approved_by' => $approvedBy->value])
            ->where($requests->code_hash->equals($codeHash)->and(
                $requests->approved_by->isNull(),
                $requests->getDateTime('expires_at')->greater($now),
            ))) === 1;
    }

    #[Override]
    public function remove(string $browserTokenHash): bool
    {
        $requests = $this->tables->requests;

        return $this->connection->execute((new DeleteQuery($requests))->where($requests->browser_token_hash->equals($browserTokenHash))) === 1;
    }

    private function find(BooleanType $isAsked, DateTimeImmutable $now): ?InboundRequest
    {
        $requests = $this->tables->requests;
        $values = $this->connection->fetchOne((new SelectQuery())
            ->from($requests)
            ->where($isAsked->and($requests->getDateTime('expires_at')->greater($now)))
            ->select($requests->all()));

        if ($values === null) {
            return null;
        }

        $row = new Row($values);
        $startedBy = $row->textOrNull('started_by');
        $approvedBy = $row->textOrNull('approved_by');

        return new InboundRequest(
            $row->text('code_hash'),
            $row->text('browser_token_hash'),
            new ProviderType($row->text('type')),
            new Action($row->text('action')),
            $startedBy === null ? null : new UserId($startedBy),
            $row->textOrNull('origin'),
            $row->moment('created_at'),
            $row->moment('expires_at'),
            $approvedBy === null ? null : new ChannelAddress($approvedBy),
        );
    }
}
