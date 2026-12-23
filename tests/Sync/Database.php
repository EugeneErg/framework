<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use EugeneErg\Framework\Sync\SyncTables;
use EugeneErg\PreparerPdo\Connection;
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

    public function __construct(private Driver $driver)
    {
        $this->pdo = new PDO($driver->setting(), $driver->setting('_USER'), $driver->setting('_PASSWORD'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $this->schema = 'test' . (int) getenv('TEST_TOKEN'); // the mutation tests go in several processes

        $this->use();
        $this->connection = new Connection($this->pdo);
        $this->tables = new SyncTables();
        $this->counters = new Table('counters', columns: [
            'id' => Column::bigInt()->primaryKey(),
            'revision' => Column::bigInt(),
            'title' => Column::text(),
        ]);
        $this->lines = new Table('notes', columns: ['id' => Column::bigInt()->identity()->primaryKey(), 'line' => Column::text()]);
    }

    public function isMySql(): bool
    {
        return $this->driver === Driver::MySql;
    }

    /** Whether another process is in the middle of a work. */
    public function isBusy(): bool
    {
        return $this->values($this->isMySql()
            ? 'SELECT count(*) FROM information_schema.innodb_trx WHERE trx_rows_modified > 0'
            : "SELECT count(*) FROM pg_stat_activity WHERE state = 'idle in transaction'") !== [0];
    }

    /** @return list<mixed> the first column */
    public function values(string $query): array
    {
        $statement = $this->pdo->query($query);

        return $statement === false ? [] : array_values($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Without a table. */
    public function clear(): void
    {
        if ($this->isMySql()) {
            $this->pdo->exec("DROP DATABASE IF EXISTS {$this->schema}");
        } else {
            $this->pdo->exec("DROP SCHEMA IF EXISTS {$this->schema} CASCADE");
            $this->pdo->exec("CREATE SCHEMA {$this->schema}");
        }

        $this->use();
    }

    public function reset(): void
    {
        $this->clear();

        foreach ([...$this->tables->create(), new CreateTable($this->counters), new CreateTable($this->lines)] as $statement) {
            $this->connection->execute($statement);
        }

        $this->pdo->exec("INSERT INTO counters VALUES (1, 0, 'new'), (2, 0, 'new')");
    }

    private function use(): void
    {
        if ($this->isMySql()) {
            $this->pdo->exec("CREATE DATABASE IF NOT EXISTS {$this->schema}");
            $this->pdo->exec("USE {$this->schema}");
        } else {
            $this->pdo->exec("SET search_path TO {$this->schema}");
        }
    }
}
