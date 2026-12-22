# eugene-erg/framework

A PHP framework assembled from independent libraries: explicit modules, the whole wiring checked before the first request, no facades and no global state.

> **Only the storage is here yet.** The application, its modules, settings, routes and console are being designed. Nothing is stable before 1.0.

## Built from

| What for | Library |
| --- | --- |
| Data and commands of the front | [eugene-erg/sync](https://github.com/EugeneErg/sync) |
| Queries, tables, transactions | [eugeneerg/preparer](https://github.com/EugeneErg/Preparer) |

The libraries know nothing about the framework and work without it.

## The storage of sync

`sync` asks a project for promises and does not know how they are kept. Here they are kept by PostgreSQL, over the same connection as the data of the project:

```php
use EugeneErg\Framework\Sync\{DatabaseJournal, DatabaseMarks, DatabaseWork, SyncTables};
use EugeneErg\Preparer\Database\Connection;

$connection = new Connection($pdo);
$tables = new SyncTables();              // $tables->create() gives the statements which create them

$sync = new Sync(
    // …
    work: new DatabaseWork($connection),
    journal: new DatabaseJournal($connection, $tables, $clock),
    marks: new DatabaseMarks($connection, $tables, $clock),
);
```

- **One connection.** A command, the changes it makes and its place in the journal are one transaction. Give the same `Connection` to your own code.
- **A repeated command waits** at the row of the journal until the first one ends, and gets its answer.
- **REPEATABLE READ.** When others have changed what a command had read, it begins again, up to five times, and then fails; the client sends it again. So a handler changes only the database, and leaves the rest to `Context::afterwards()`.
- `DatabaseJournal::forget()` and `DatabaseMarks::forget()` remove what is out of date.

## Development

```bash
DATABASE='pgsql:host=127.0.0.1;dbname=framework' DATABASE_USER=postgres DATABASE_PASSWORD=postgres composer check
```

The tests need PostgreSQL. Some of them start several server processes, to see what happens at the same moment.
