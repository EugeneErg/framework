<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\Auths\Proof;
use EugeneErg\Auths\ValueObjects\UserId;

/**
 * What signing in asks the application about its users. By default there is no table of them: an id is made up for a new
 * one, and everybody is let in.
 */
interface Users
{
    /**
     * Somebody has proved that the address is his, and no user has it yet. Make a row in your table of users: it is one
     * transaction with writing down whose the address is, so there is no user without an address.
     *
     * @param Proof $proof the address, and of what kind it is
     *
     * @return null|UserId null when strangers are not registered
     */
    public function register(Proof $proof): ?UserId;

    /** Whether he may sign in now. When you block somebody, end his sessions too: `$sessions->endAll($user)`. */
    public function mayEnter(UserId $user): bool;
}
