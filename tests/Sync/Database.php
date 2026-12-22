<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use EugeneErg\Framework\Sync\SyncTables;
use EugeneErg\Preparer\Database\Connection;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;
use PDO;

/** The database of the tests: every process connects to it by itself. */
final readonly class Database
{
    public PDO $pdo;
    public Connection $connection;
    public SyncTables $tables;
    public Table $counters;
    public Table $lines;
    private string $schema;

    public function __construct()
    {
        $this->pdo = new PDO((string) getenv('DATABASE'), (string) getenv('DATABASE_USER'), (string) getenv('DATABASE_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->schema = 'test' . (int) getenv('TEST_TOKEN'); // the mutation tests go in several processes
        $this->pdo->exec("SET search_path TO {$this->schema}");
        $this->connection = new Connection($this->pdo);
        $this->tables = new SyncTables();
        $this->counters = new Table('counters', columns: [
            'id' => Column::bigInt()->primaryKey(),
            'revision' => Column::bigInt(),
            'title' => Column::text(),
        ]);
        $this->lines = new Table('lines', columns: ['id' => Column::bigInt()->identity()->primaryKey(), 'line' => Column::text()]);
    }

    /** @return list<mixed> the first column */
    public function values(string $query): array
    {
        $statement = $this->pdo->query($query);

        return $statement === false ? [] : array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    public function reset(): void
    {
        $this->pdo->exec("DROP SCHEMA IF EXISTS {$this->schema} CASCADE; CREATE SCHEMA {$this->schema}");

        foreach ([...$this->tables->create(), new CreateTable($this->counters), new CreateTable($this->lines)] as $statement) {
            $this->connection->execute($statement);
        }

        $this->pdo->exec("INSERT INTO counters VALUES (1, 0, 'new'), (2, 0, 'new')");
    }
}
