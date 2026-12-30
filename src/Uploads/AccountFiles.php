<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use EugeneErg\Sync\Contracts\Files;
use EugeneErg\Uploads\Uploads;
use Override;

/**
 * The commands of sync find the files their users have brought, by the names the front has made.
 *
 * @internal
 */
final readonly class AccountFiles implements Files
{
    public function __construct(private Uploads $uploads) {}

    #[Override]
    public function find(string $account, string $name): ?string
    {
        return $this->uploads->ready($account, $name)?->id;
    }
}
