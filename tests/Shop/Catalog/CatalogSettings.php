<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Catalog;

use EugeneErg\Assert\Attributes as A;
use EugeneErg\AssertEnv\Secret;

final readonly class CatalogSettings
{
    public function __construct(
        #[A\From('CATALOG_TOKEN')]
        public Secret $token,
        #[A\From('CATALOG_LIMIT'), A\Between(1, 100)]
        public int $limit = 20,
    ) {}
}
