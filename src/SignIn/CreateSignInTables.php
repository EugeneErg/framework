<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Migrations\Migration;
use Override;

/**
 * The tables as they were in the first version. When SignInTables change, this one keeps the old ones, and the change is
 * a migration of its own.
 *
 * @internal
 */
final readonly class CreateSignInTables implements Migration
{
    public function __construct(private SignInTables $tables) {}

    #[Override]
    public function name(): string
    {
        return 'sign-in:tables';
    }

    #[Override]
    public function steps(): array
    {
        return $this->tables->create();
    }
}
