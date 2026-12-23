# eugene-erg/framework

A PHP framework assembled from independent libraries: explicit modules, the whole wiring checked before the first request, no facades and no global state.

> **Here are the modules, the settings and the check.** Routes, sync, the console and migrations are being designed. Nothing is stable before 1.0.

## Built from

| What for | Library |
| --- | --- |
| Services and the check of their wiring | [eugene-erg/assert-container](https://github.com/EugeneErg/assert-container) |
| Settings and secrets | [eugene-erg/assert-env](https://github.com/EugeneErg/assert-env) |

The libraries know nothing about the framework and work without it.

To come: [eugene-erg/router](https://github.com/EugeneErg/router) for addresses, [eugene-erg/sync](https://github.com/EugeneErg/sync) with [eugene-erg/sync-preparer](https://github.com/EugeneErg/sync-preparer) for the data and the commands of the front.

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

## Development

```bash
composer check   # code style, PHPStan at the highest level, tests, mutation tests
```
