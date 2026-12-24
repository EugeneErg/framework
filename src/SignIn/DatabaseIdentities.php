<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use DateTimeImmutable;
use EugeneErg\Auths\Identity\Identity;
use EugeneErg\Auths\Identity\IdentityRepositoryInterface;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Framework\Database\Row;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Query\DeleteQuery;
use EugeneErg\Preparer\Query\InsertQuery;
use EugeneErg\Preparer\Query\SelectQuery;
use EugeneErg\Preparer\Type\BooleanType;
use Override;

final readonly class DatabaseIdentities implements IdentityRepositoryInterface
{
    public function __construct(private Connection $connection, private SignInTables $tables) {}

    #[Override]
    public function findOwner(ProviderType $type, ChannelAddress $address): ?UserId
    {
        $identities = $this->tables->identities;
        $row = $this->connection->fetchOne((new SelectQuery())
            ->from($identities)
            ->where($this->is($type, $address))
            ->select(['user_id' => $identities->user_id]));

        return $row === null ? null : new UserId((new Row($row))->text('user_id'));
    }

    #[Override]
    public function findByUser(UserId $userId): array
    {
        $identities = $this->tables->identities;
        $rows = $this->connection->fetchAll((new SelectQuery())
            ->from($identities)
            ->where($identities->user_id->equals($userId->value))
            ->orderBy($identities->created_at)
            ->orderBy($identities->type)
            ->orderBy($identities->address)
            ->select(['type' => $identities->type, 'address' => $identities->address, 'created_at' => $identities->created_at]));

        return array_map(static function (array $values): Identity {
            $row = new Row($values);

            return new Identity(new ProviderType($row->text('type')), new ChannelAddress($row->text('address')), $row->moment('created_at'));
        }, $rows);
    }

    #[Override]
    public function claim(ProviderType $type, ChannelAddress $address, UserId $userId, DateTimeImmutable $createdAt): bool
    {
        return $this->connection->execute((new InsertQuery($this->tables->identities))
            ->set(['type' => $type->value, 'address' => $address->value, 'user_id' => $userId->value, 'created_at' => $createdAt])
            ->onConflictDoNothing('type', 'address')) === 1;
    }

    #[Override]
    public function release(ProviderType $type, ChannelAddress $address, UserId $userId): bool
    {
        return $this->connection->execute((new DeleteQuery($this->tables->identities))
            ->where($this->is($type, $address)->and($this->tables->identities->user_id->equals($userId->value)))) === 1;
    }

    private function is(ProviderType $type, ChannelAddress $address): BooleanType
    {
        return $this->tables->identities->type->equals($type->value)->and($this->tables->identities->address->equals($address->value));
    }
}
