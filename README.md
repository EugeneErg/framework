# eugene-erg/framework

A PHP framework assembled from independent libraries: explicit modules, the whole wiring checked before the first request, no facades and no global state.

> **Here are the modules, the settings, the check and the storage of sync.** Routes, the console and migrations are being designed. Nothing is stable before 1.0.

## Built from

| What for | Library |
| --- | --- |
| Data and commands of the front | [eugene-erg/sync](https://github.com/EugeneErg/sync) |
| Services and the check of their wiring | [eugene-erg/assert-container](https://github.com/EugeneErg/assert-container) |
| Settings and secrets | [eugene-erg/assert-env](https://github.com/EugeneErg/assert-env) |
| Queries, tables, transactions | [eugeneerg/preparer](https://github.com/EugeneErg/Preparer) |

The libraries know nothing about the framework and work without it.

## An application

One file lists the modules. The site, the console and the tests take it:

```php
// app.php
return new App(new SharedModule(), new CatalogModule(), new MarketModule());
```

```php
$services = (require 'app.php')->start(new Environment(getenv()));   // the container
```

## A module

```php
namespace Shop\Catalog;

final class CatalogModule implements Module
{
    public function define(Definition $module): void
    {
        $module->uses(SharedModule::class);                              // whose shared services it takes
        $module->settings(CatalogSettings::class);                       // made of the environment
        $module->bind(CategoryRepository::class, CategoriesInDatabase::class);
        $module->share(CategoryNames::class);                            // what others may take
    }
}
```

Nothing is found by scanning folders. `bind()` takes what [the container](https://github.com/EugeneErg/assert-container) does: a class that stands for this one, data of the constructor, a closure or an object. A class with nothing to say about it is not named at all.

A module owns the classes of its namespace. A class of a library belongs to the module that binds it, and to nobody when no module does: then it is free for all.

## The check

```php
$report = (require 'app.php')->check();   // in CI: nothing is made, no database is needed

foreach ($report->problems as $problem) {
    echo $problem->text(), PHP_EOL;
}
```

| A mistake | What is told |
| --- | --- |
| No class stands for an interface | `Names: It cannot be built: say which class stands for it.` |
| Two modules bind one class | `Both CatalogModule and MarketModule tell how to make it: leave it to one of them.` |
| A service takes an inner class of another module | `Its Offers takes Names, which CatalogModule does not share.` |
| A module takes from one it does not name | `… but does not say uses(CatalogModule).` |
| Modules use each other | `The modules use each other in a circle: CatalogModule → MarketModule → CatalogModule.` |
| A class asks for the container | `name what it needs in its constructor` |

The values of the settings are checked by `check(new Environment(...))`, and at every `start()`: the application does not start with a wrong one, and tells all of them at once. A binding repeated and a module that is not there do not let it start either.

**The check sees what constructors and closures take.** A call of a static method or `new` of a class of another module it does not see: that is for a tool that reads code, such as deptrac.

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
