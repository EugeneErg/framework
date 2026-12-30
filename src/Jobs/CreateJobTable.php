<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Jobs;

use EugeneErg\Migrations\Migration;
use Override;

/**
 * The table as it was in the first version. When JobTables change, this one keeps the old one, and the change is a
 * migration of its own.
 *
 * @internal
 */
final readonly class CreateJobTable implements Migration
{
    public function __construct(private JobTables $tables) {}

    #[Override]
    public function name(): string
    {
        return 'jobs:table';
    }

    #[Override]
    public function steps(): array
    {
        return $this->tables->create();
    }
}
