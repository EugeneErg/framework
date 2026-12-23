<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use EugeneErg\Framework\Tests\Sync\Driver;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;

/**
 * The tables as the database has them. Those who have done the migration never do it again, so a change here means one
 * more migration, and not another expectation.
 *
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class TablesTest extends StorageCase
{
    public function testTheColumns(): void
    {
        self::assertSame([
            'auth_attempts.login_hash 64',
            'auth_authorizations.state_hash 64',
            'auth_authorizations.browser_token_hash 64',
            'auth_authorizations.type 50',
            'auth_authorizations.action 255',
            'auth_authorizations.started_by 255',
            'auth_challenges.id 64',
            'auth_challenges.type 50',
            'auth_challenges.address 255',
            'auth_challenges.action 255',
            'auth_challenges.started_by 255',
            'auth_challenges.code_hash 64',
            'auth_identities.type 50',
            'auth_identities.address 255',
            'auth_identities.user_id 255',
            'auth_limits.name 64',
            'auth_requests.code_hash 64',
            'auth_requests.browser_token_hash 64',
            'auth_requests.type 50',
            'auth_requests.action 255',
            'auth_requests.started_by 255',
            'auth_requests.approved_by 255',
        ], $this->database->values("SELECT table_name || '.' || column_name || ' ' || character_maximum_length FROM information_schema.columns WHERE table_schema = current_schema() AND table_name LIKE 'auth\\_%' AND character_maximum_length IS NOT NULL ORDER BY table_name, ordinal_position"));
    }

    public function testTheIndexes(): void
    {
        self::assertSame([
            'auth_attempts_created_at (created_at)',
            'auth_attempts_login_hash (login_hash, created_at)',
            'UNIQUE auth_attempts_pkey (id)',
            'auth_authorizations_expires_at (expires_at)',
            'UNIQUE auth_authorizations_pkey (state_hash)',
            'auth_challenges_address (type, address, created_at)',
            'auth_challenges_created_at (created_at)',
            'UNIQUE auth_challenges_pkey (id)',
            'UNIQUE auth_identities_pkey (type, address)',
            'auth_identities_user_id (user_id)',
            'UNIQUE auth_limits_pkey (name)',
            'auth_limits_used_at (used_at)',
            'UNIQUE auth_requests_browser_token_hash (browser_token_hash)',
            'auth_requests_expires_at (expires_at)',
            'UNIQUE auth_requests_pkey (code_hash)',
        ], $this->database->values("SELECT regexp_replace(indexdef, 'CREATE (.*)INDEX (\\S+) ON \\S+ USING btree', '\\1\\2') FROM pg_indexes WHERE schemaname = current_schema() AND tablename LIKE 'auth\\_%' ORDER BY indexname"));
    }

    #[Override]
    protected function driver(): Driver
    {
        return Driver::PostgreSql;
    }
}
