<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignIn;

use EugeneErg\Migrations\Migration;
use Override;

/**
 * The table as it was in the first version: a change of it is a migration of its own.
 *
 * @internal
 */
final readonly class CreateSessionTable implements Migration
{
    public function __construct(private SessionTable $table) {}

    #[Override]
    public function name(): string
    {
        return 'sign-in:sessions';
    }

    #[Override]
    public function steps(): array
    {
        return $this->table->create();
    }
}
