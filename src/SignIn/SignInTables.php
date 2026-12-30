<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Ddl\DdlStatement;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;

/**
 * Where auths keeps the addresses of users and what waits for an answer. No code and no token is there, only their hashes.
 *
 * @internal
 */
final readonly class SignInTables
{
    /** Whose an address is. */
    public Table $identities;

    /** The codes that were sent. */
    public Table $challenges;

    /** The authorizations that wait for a user to come back from a provider. */
    public Table $authorizations;

    /** The codes that wait to be sent to a bot. */
    public Table $requests;

    /** The passwords that were tried. */
    public Table $attempts;

    /** A row for each address or login with a limit: those who come at the same moment wait for one another at it. */
    public Table $limits;

    public function __construct()
    {
        $this->identities = (new Table('auth_identities', columns: [
            'type' => Column::varchar(50),
            'address' => Column::varchar(255),
            'user_id' => Column::varchar(255),
            'created_at' => Column::timestampTz(),
        ]))->primaryKey('type', 'address');
        $this->challenges = new Table('auth_challenges', columns: [
            'id' => Column::varchar(64)->primaryKey(),
            'type' => Column::varchar(50),
            'address' => Column::varchar(255),
            'action' => Column::varchar(255),
            'started_by' => Column::varchar(255)->nullable(),
            'code_hash' => Column::varchar(64),
            'attempts' => Column::integer(),
            'is_consumed' => Column::boolean(),
            'created_at' => Column::timestampTz(),
            'expires_at' => Column::timestampTz(),
        ]);
        $this->authorizations = new Table('auth_authorizations', columns: [
            'state_hash' => Column::varchar(64)->primaryKey(),
            'browser_token_hash' => Column::varchar(64),
            'type' => Column::varchar(50),
            'action' => Column::varchar(255),
            'started_by' => Column::varchar(255)->nullable(),
            'redirect_uri' => Column::text(),
            'created_at' => Column::timestampTz(),
            'expires_at' => Column::timestampTz(),
        ]);
        $this->requests = new Table('auth_requests', columns: [
            'code_hash' => Column::varchar(64)->primaryKey(),
            'browser_token_hash' => Column::varchar(64),
            'type' => Column::varchar(50),
            'action' => Column::varchar(255),
            'started_by' => Column::varchar(255)->nullable(),
            'origin' => Column::text()->nullable(),
            'approved_by' => Column::varchar(255)->nullable(),
            'created_at' => Column::timestampTz(),
            'expires_at' => Column::timestampTz(),
        ]);
        $this->attempts = new Table('auth_attempts', columns: [
            'id' => Column::bigInt()->identity()->primaryKey(),
            'login_hash' => Column::varchar(64),
            'created_at' => Column::timestampTz(),
        ]);
        $this->limits = new Table('auth_limits', columns: [
            'name' => Column::varchar(64)->primaryKey(),
            'used_at' => Column::timestampTz(),
        ]);
    }

    /** @return list<DdlStatement> */
    public function create(): array
    {
        return [
            new CreateTable($this->identities),
            new CreateTable($this->challenges),
            new CreateTable($this->authorizations),
            new CreateTable($this->requests),
            new CreateTable($this->attempts),
            new CreateTable($this->limits),
            new CreateIndex('auth_identities_user_id', $this->identities, [$this->identities->user_id]),
            new CreateIndex('auth_challenges_address', $this->challenges, [$this->challenges->type, $this->challenges->address, $this->challenges->created_at]),
            new CreateIndex('auth_challenges_created_at', $this->challenges, [$this->challenges->created_at]),
            new CreateIndex('auth_authorizations_expires_at', $this->authorizations, [$this->authorizations->expires_at]),
            new CreateIndex('auth_requests_browser_token_hash', $this->requests, [$this->requests->browser_token_hash], unique: true),
            new CreateIndex('auth_requests_expires_at', $this->requests, [$this->requests->expires_at]),
            new CreateIndex('auth_attempts_login_hash', $this->attempts, [$this->attempts->login_hash, $this->attempts->created_at]),
            new CreateIndex('auth_attempts_created_at', $this->attempts, [$this->attempts->created_at]),
            new CreateIndex('auth_limits_used_at', $this->limits, [$this->limits->used_at]),
        ];
    }
}
