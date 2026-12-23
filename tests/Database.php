<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use PDO;

/** The database of the tests: the variables DATABASE_PGSQL, DATABASE_PGSQL_USER and DATABASE_PGSQL_PASSWORD tell where it is. */
final readonly class Database
{
    public PDO $pdo;

    /** Empty, and of its own for every process of the mutation tests. */
    public function __construct()
    {
        $this->pdo = new PDO((string) getenv('DATABASE_PGSQL'), (string) getenv('DATABASE_PGSQL_USER'), (string) getenv('DATABASE_PGSQL_PASSWORD'));
        $schema = 'framework' . (int) getenv('TEST_TOKEN');
        $this->pdo->exec("SET client_min_messages TO warning; DROP SCHEMA IF EXISTS {$schema} CASCADE; CREATE SCHEMA {$schema}; SET search_path TO {$schema}");
    }

    /** @return list<mixed> the first column */
    public function values(string $query): array
    {
        $statement = $this->pdo->query($query);

        return $statement === false ? [] : array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }
}
