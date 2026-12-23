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
use Override;

/**
 * Keeps in the database what auths has to remember, so that a module of the application takes Otp, OAuth, InboundCode,
 * Password and Identities at once. It takes the Connection some module shares.
 */
final readonly class SignInModule implements Module
{
    #[Override]
    public function define(Definition $module): void
    {
        $module->bind(ChallengeRepositoryInterface::class, DatabaseChallenges::class);
        $module->bind(IdentityRepositoryInterface::class, DatabaseIdentities::class);
        $module->bind(AuthorizationRepositoryInterface::class, DatabaseAuthorizations::class);
        $module->bind(InboundRequestRepositoryInterface::class, DatabaseInboundRequests::class);
        $module->bind(AttemptRepositoryInterface::class, DatabaseAttempts::class);
        $module->share(ChallengeRepositoryInterface::class, IdentityRepositoryInterface::class, AuthorizationRepositoryInterface::class, InboundRequestRepositoryInterface::class, AttemptRepositoryInterface::class);
        $module->migrations(CreateSignInTables::class);
        $module->command(ForgetSignIns::class);
    }
}
