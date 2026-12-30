<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Database;

use EugeneErg\AssertEnv\Secret;
use EugeneErg\Assert\Attributes as A;

/**
 * Where the database is.
 *
 * @internal
 */
final readonly class DatabaseSettings
{
    /** @param string $dsn of PDO: "pgsql:host=127.0.0.1;dbname=shop" or "mysql:host=127.0.0.1;dbname=shop;charset=utf8mb4" */
    public function __construct(
        #[A\From('DATABASE_DSN'), A\Regex('/^(pgsql|mysql):/')]
        public string $dsn,
        #[A\From('DATABASE_USER')]
        public ?string $user = null,
        #[A\From('DATABASE_PASSWORD')]
        public ?Secret $password = null,
    ) {}
}
