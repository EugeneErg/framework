<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Auths\Identity\IdentityRepositoryInterface;
use EugeneErg\Auths\Inbound\InboundRequestRepositoryInterface;
use EugeneErg\Auths\OAuth\AuthorizationRepositoryInterface;
use EugeneErg\Auths\Otp\ChallengeRepositoryInterface;
use EugeneErg\Auths\Password\AttemptRepositoryInterface;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use EugeneErg\Sessions\BearerToken;
use EugeneErg\Sessions\SessionRepository;
use EugeneErg\Sessions\TokenSource;
use EugeneErg\Sync\Contracts\Accounts;
use Override;

/**
 * Keeps in the database what auths and sessions have to remember, so that a module of the application takes Otp, OAuth,
 * InboundCode, Password, Identities and Sessions at once. It takes the Connection some module shares.
 */
final readonly class SignInModule implements Module
{
    #[Override]
    public function define(Definition $module): void
    {
        $module->offer(ChallengeRepositoryInterface::class, DatabaseChallenges::class);
        $module->offer(IdentityRepositoryInterface::class, DatabaseIdentities::class);
        $module->offer(AuthorizationRepositoryInterface::class, DatabaseAuthorizations::class);
        $module->offer(InboundRequestRepositoryInterface::class, DatabaseInboundRequests::class);
        $module->offer(AttemptRepositoryInterface::class, DatabaseAttempts::class);
        $module->offer(SessionRepository::class, DatabaseSessions::class);
        $module->offer(Accounts::class, SessionAccounts::class);
        $module->offer(TokenSource::class, BearerToken::class); // of sync, which has one entry; a route tells it by its access
        $module->share(Accounts::class, SignedIn::class, SignedInByCookie::class, SessionRepository::class, ChallengeRepositoryInterface::class, IdentityRepositoryInterface::class, AuthorizationRepositoryInterface::class, InboundRequestRepositoryInterface::class, AttemptRepositoryInterface::class);
        $module->migrations(CreateSignInTables::class, CreateSessionTable::class);
        $module->commands(ForgetSignIns::class);
    }
}
