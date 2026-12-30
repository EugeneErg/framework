<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use EugeneErg\Migrations\Migration;
use Override;

/**
 * The table as it was in the first version. When UploadTable changes, this one keeps the old one, and the change is a migration of its own.
 *
 * @internal
 */
final readonly class CreateUploadTable implements Migration
{
    public function __construct(private UploadTable $table) {}

    #[Override]
    public function name(): string
    {
        return 'uploads:table';
    }

    #[Override]
    public function steps(): array
    {
        return $this->table->create();
    }
}
