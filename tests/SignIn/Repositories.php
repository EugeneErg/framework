<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use DateTimeImmutable;
use EugeneErg\Auths\Inbound\InboundRequest;
use EugeneErg\Auths\OAuth\Authorization;
use EugeneErg\Auths\Otp\Challenge;
use EugeneErg\Auths\Otp\ChallengeId;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Auths\ValueObjects\ProviderType;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Framework\SignIn\DatabaseAttempts;
use EugeneErg\Framework\SignIn\DatabaseAuthorizations;
use EugeneErg\Framework\SignIn\DatabaseChallenges;
use EugeneErg\Framework\SignIn\DatabaseIdentities;
use EugeneErg\Framework\SignIn\DatabaseInboundRequests;
use EugeneErg\Framework\SignIn\Limits;
use EugeneErg\Framework\SignIn\SignInTables;
use EugeneErg\Framework\Tests\Sync\Database;
use LogicException;

/** What the processes of the tests ask of the storage at the same moment; the number is of the process. */
final readonly class Repositories
{
    private DatabaseChallenges $challenges;
    private DatabaseIdentities $identities;
    private DatabaseAuthorizations $authorizations;
    private DatabaseInboundRequests $requests;
    private DatabaseAttempts $attempts;
    private DateTimeImmutable $now;

    public function __construct(Database $database)
    {
        $tables = new SignInTables();
        $limits = new Limits($database->connection, $tables);
        $this->challenges = new DatabaseChallenges($database->connection, $tables, $limits);
        $this->identities = new DatabaseIdentities($database->connection, $tables);
        $this->authorizations = new DatabaseAuthorizations($database->connection, $tables);
        $this->requests = new DatabaseInboundRequests($database->connection, $tables);
        $this->attempts = new DatabaseAttempts($database->connection, $tables, $limits);
        $this->now = new DateTimeImmutable('2026-01-01 00:00:00+00');
    }

    public function prepare(): void
    {
        [$type, $action, $later] = [new ProviderType('email'), new Action('sign-in'), $this->now->modify('+1 hour')];
        $this->challenges->add(new Challenge(new ChallengeId('ready'), $type, new ChannelAddress('ready'), $action, null, 'hash', $this->now, $later), 1, $this->now->modify('-1 hour'));
        $this->authorizations->add(new Authorization('state', 'browser', $type, $action, null, 'https://example.com', $this->now, $later));
        $this->requests->add(new InboundRequest('code', 'browser', $type, $action, null, null, $this->now, $later));
        $this->requests->add(new InboundRequest('code 2', 'browser 2', $type, $action, null, null, $this->now, $later));
    }

    public function ask(string $what, int $number): bool
    {
        $type = new ProviderType('email');
        $since = $this->now->modify('-1 hour');

        return match ($what) {
            'send' => $this->challenges->add(new Challenge(new ChallengeId("id {$number}"), $type, new ChannelAddress('anna'), new Action('sign-in'), null, 'hash', $this->now, $this->now->modify('+1 hour')), 3, $since),
            'guess' => $this->challenges->attempt(new ChallengeId('ready'), 3, $this->now) !== null,
            'consume' => $this->challenges->consume(new ChallengeId('ready'), $this->now),
            'password' => $this->attempts->add('login', 3, $since, $this->now),
            'claim' => $this->identities->claim($type, new ChannelAddress('anna'), new UserId("user {$number}"), $this->now),
            'take' => $this->authorizations->take('state', $this->now) !== null,
            'approve' => $this->requests->approve('code', new ChannelAddress("user {$number}"), $this->now),
            'remove' => $this->requests->remove('browser 2'),
            default => throw new LogicException($what),
        };
    }
}
