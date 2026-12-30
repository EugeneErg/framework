# eugene-erg/framework

A PHP framework assembled from independent libraries: explicit modules, the whole wiring checked before the first request, no facades and no global state.

> **Here are the modules, the settings, the check, HTTP, the console, migrations, the storage of sync, the jobs of the background, and signing in.** [What is promised](#what-is-promised) may change in a minor version until 1.0.

## Built from

| What for | Library |
| --- | --- |
| Services and the check of their wiring | [eugene-erg/assert-container](https://github.com/EugeneErg/assert-container) |
| Settings and secrets | [eugene-erg/assert-env](https://github.com/EugeneErg/assert-env) |
| Data and commands of the front | [eugene-erg/sync](https://github.com/EugeneErg/sync) |
| Addresses of their own | [eugene-erg/router](https://github.com/EugeneErg/router) |
| The input and the errors | [eugene-erg/assert-http](https://github.com/EugeneErg/assert-http) |
| Who somebody is, and that he has signed in | [eugene-erg/auths](https://github.com/EugeneErg/auths), [eugene-erg/sessions](https://github.com/EugeneErg/sessions) |
| A front on another domain | [chubbyphp/chubbyphp-cors](https://github.com/chubbyphp/chubbyphp-cors) |
| Commands of the console | [eugene-erg/assert-console](https://github.com/EugeneErg/assert-console) |
| Queries to PostgreSQL and MySQL | [eugeneerg/preparer](https://github.com/EugeneErg/Preparer), [preparer-pdo](https://github.com/EugeneErg/preparer-pdo), [preparer-assert](https://github.com/EugeneErg/preparer-assert) |
| Changes of the database | [eugene-erg/migrations](https://github.com/EugeneErg/migrations) |
| Work of the background | [eugene-erg/jobs](https://github.com/EugeneErg/jobs) |
| Files of the users | [eugene-erg/uploads](https://github.com/EugeneErg/uploads) |

The libraries know nothing about the framework and work without it.

## An application

One file lists the modules. The site, the console and the tests take it:

```php
// app.php
return new App(
    new WebModule(),        // ready modules of the framework
    new DatabaseModule(),
    new SyncModule(),
    new SignInModule(),
    new SharedModule(),     // your own
    new CatalogModule(),
    new MarketModule(),
);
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
        $module->sync(Categories::class);                                // data and commands for the front
        $module->route('GET', '/export/{name}', Export::class, OnlyStaff::class);
        $module->signals(ToBrowsers::class);                             // by what the clients are told of a change
        $module->commands(RebuildTree::class);                            // php console categories:rebuild
        $module->migrations(CreateCategories::class, AddDepth::class);   // changes of the database
    }
}
```

Nothing is found by scanning folders. `bind()` takes what [the container](https://github.com/EugeneErg/assert-container) does: a class that stands for this one, data of the constructor, a closure or an object. A class with nothing to say about it is not named at all.

A module owns the classes of its namespace. A class of a library belongs to the module that binds it, and to nobody when no module does: then it is free for all.

A class or an interface of a library that a module shares may be taken without `uses()`: it is a word known to all, and the module behind it may be replaced. For a class of the module itself both are needed, `share()` there and `uses()` here.

## Ready modules

| Module | What it gives | What it takes from the environment |
| --- | --- | --- |
| `Database\DatabaseModule` | one `Connection` of [preparer-pdo](https://github.com/EugeneErg/preparer-pdo) to PostgreSQL or MySQL 8.0, opened when it is needed; `fetchAll($query, class: Order::class)` makes [objects of the rows](https://github.com/EugeneErg/preparer-assert) | `DATABASE_DSN`, `DATABASE_USER`, `DATABASE_PASSWORD` |
| `Http\WebModule` | the factories of PSR-17, by [nyholm/psr7](https://github.com/Nyholm/psr7), `Requests` and the format of the errors | |
| `Cors\CorsModule` | a front on another domain may ask the application, by [chubbyphp-cors](https://github.com/chubbyphp/chubbyphp-cors) | `CORS_ORIGINS` |
| `Sync\SyncModule` | the journal, the marks and the transactions of sync in that database, their tables as a migration, the command `sync:forget` | |
| `Jobs\JobsModule` | the [jobs](https://github.com/EugeneErg/jobs) of the background in that database, their table as a migration | |
| `SignIn\SignInModule` | the storage of [auths](https://github.com/EugeneErg/auths) and [sessions](https://github.com/EugeneErg/sessions) in that database, their tables as migrations; the accesses `SignedIn` and `SignedInByCookie` for routes; who asks, for sync; the command `sign-in:forget` | |
| `SignInByCode\SignInByCodeModule` | [signing in](#signing-in) by a code sent to an email, a phone or by a messenger, on top of `SignInModule`: the routes `/sign-in/code`, `/sign-in` and `/sign-out` | `CODE_SECRET`, `CODES_BY`, `MAIL_FROM` |
| `Uploads\UploadsModule` | takes [files](#files) by pieces at `/files`; what files there are is in that database, their table as a migration; the command `uploads:forget` | `UPLOADS_FOLDER` |
| `Health\HealthModule` | [whether the site works](#health): the address `/health` and the command `health` | |

They only join the libraries, so there is almost nothing to configure in them. Not all of one suits you?

- **A part of it**: bind that contract in a module of yours. `WebModule`, `SyncModule`, `JobsModule`, `SignInModule`, `SignInByCodeModule` and `UploadsModule` do not `bind()` but `offer()`: an offer is taken when nobody binds. So does `DatabaseModule` with the `RowMapper`. So may a module that you write for others; the settings that only an offer needs are named with it, `offer(Bytes::class, …, UploadSettings::class)`, and are not asked for when it is not taken.
- **The whole**: leave it out, and write a module of your own that binds and shares the same contracts.

**`sync:forget`** removes what is out of date: run it every day. A command is remembered for 30 days, and `--days` says otherwise; sent again after that, it would be done twice.

How the storage of sync works:

- **One connection.** A command, the changes it makes and its place in the journal are one transaction. Take the same `Connection` in your own code.
- **A repeated command waits** at the row of the journal until the first one ends, and gets its answer.
- **Nobody changes unseen what a command had read.** PostgreSQL refuses to write over the changes of others at REPEATABLE READ; MySQL needs SERIALIZABLE for that, and the right one is taken by itself. The command begins again then, up to five times, and after that fails; the client sends it again. So a handler changes only the database, and leaves the rest to `Context::afterwards()`.
- **On MySQL a command locks what it reads**, so those who work with the same records wait for each other. Read there no more than the command needs.
- The id of an account and a temporary id are at most 255 characters.

### Signing in

`SignInByCodeModule` sends a code to an address, and lets in whoever enters it; a new address is a new user. It stands on `SignInModule`, which keeps in the database what has to be remembered:

```php
new SignInModule(),
new SignInByCodeModule(),
```

| | |
| --- | --- |
| `POST /sign-in/code` | sends a code to the `address`, answers by its `id` |
| `POST /sign-in` | takes the `id` and the `code`, answers by the `user` and his `token` |
| `POST /sign-out` | ends the session of the token |

`CODE_SECRET` is at least 32 random bytes. `CODES_BY=log` writes the codes to the log, for the computer where the site is made, and `CODES_BY=mail` sends them by `mail()`, from `MAIL_FROM`. The rest is offered, so bind yours in its place:

| | By default |
| --- | --- |
| `CodeSenderInterface` | the two ways above; with one of your own `CODES_BY` is not needed |
| `Users` | there is no table of users: an id is made up, and everybody is let in |
| `Addresses` | emails, without regard to the case |
| `OtpPolicy` | 6 digits for 5 minutes, 5 attempts, 5 codes an hour to one address |

```php
$module->uses(SignInByCodeModule::class);
$module->bind(Users::class, Buyers::class);

final readonly class Buyers implements Users
{
    public function register(Proof $proof): UserId              // in one transaction with writing down whose the address is
    {
        return new UserId((string) $this->buyers->add($proof->address->value));
    }

    public function mayEnter(UserId $user): bool                // when you block somebody, end his sessions too: endAll()
    {
        return !$this->buyers->isBlocked((int) $user->value);
    }
}
```

`Users` and `Addresses` are bound only; `CodeSenderInterface` and `OtpPolicy` are of a library, so `share()` them too. For phones say `new SignInByCodeModule('phone')`, and for a cookie instead of the header `new SignInByCodeModule(isByCookie: true)`.

#### Another way to sign in

With `SignInModule` a module of yours takes `Identities` and `Sessions` at once, and binds the ways to sign in that it has:

```php
$module->settings(CodeSettings::class);
$module->bind(Otp::class, static fn(CodeSender $sender, ChallengeRepositoryInterface $challenges, ClockInterface $clock, CodeSettings $settings): Otp
    => new Otp(new ProviderType('email'), $sender, $challenges, $clock, $settings->secret->reveal()));
```

The route that lets in checks the code, and starts a session:

```php
$proof = $this->otp->verify($id, $code, new Action('sign-in'));
$userId = $this->identities->ownerOf($proof) ?? $this->register($proof);

$started = $this->sessions->start($userId->value, 'Chrome, Berlin');

return $this->json($started->token);                        // the client sends it back: "Authorization: Bearer ..."
```

After that everybody knows who asks:

```php
$module->uses(SignInModule::class);
$module->routes(SignedIn::class, new UserRoutes());                 // 401 for a guest

$session = Caller::of($request, Session::class);                    // in the handler: $session->owner is the user

#[Read('orders', OrderView::class)]
public function orders(Context $context): array                      // $context->account->id is the user
```

- **An address looks for the token in one place**, and the access says where:

  | | Who sends it |
  | --- | --- |
  | `SignedIn` | any client, in `Authorization: Bearer …` |
  | `SignedInByCookie` | a browser, in a cookie the scripts of a page do not see. The route that lets in writes it: `$this->cookie->write($response, $started)` |
  | your class | another key: of a partner, of an administrator. An `Access` has one method; answer by a `Caller`, and the handler knows him |

- **Sync has one entry**, so one place too: the header. For a cookie bind and share `TokenSource`: `$module->bind(TokenSource::class, SessionCookie::class)`.
- To tell sync more than the id, the roles for example, bind `Accounts` to a class of yours; it takes `Sessions` and `TokenSource`.
- To change how long a session is, or for a development without HTTPS, bind and share `Lifetime` or `SessionCookie`: `$module->bind(SessionCookie::class, ['name' => 'session', 'isSecure' => false])`.

How a code is sent, what the pages look like and who may register is up to you. `Password` asks for a `PasswordRepositoryInterface` too: the hashes are in your table of users.

- **Check a code or a password outside of a transaction.** Rolled back, it would forget the attempt, and there would be no limit of guesses. The storage refuses it with a `LogicException`; so a sign-in is a route, and not a command of sync.
- **The limits hold for requests made at the same moment**: the tests send them from eight processes at once.
- **`sign-in:forget`** removes the codes and attempts older than two days, and the sessions that are over: run it every day. If a limit of yours looks further back, say it by `--days`.

The time comes from `Psr\Clock\ClockInterface`: the clock of the server in UTC, until a module binds and shares another.

### Rights

What only some of the users may do is a `Right`, one class for sync and for the routes:

```php
final readonly class Moderator implements Right
{
    public function __construct(private Staff $staff) {}

    public function has(Account $account): bool
    {
        return $this->staff->isModerator($account->id);
    }
}
```

```php
#[Command('hideReview'), Needs(Moderator::class)]                                // in sync
$module->route('GET', '/reports', Reports::class, new Having(Moderator::class)); // a route
```

- **It is asked for at every request**, so a right taken away does not work at once.
- **Who has not signed in** gets 401 from such a route, and who has no right 403. The handler gets the `Session`, as with `SignedIn`; `new Having(Moderator::class, by: SignedInByCookie::class)` looks for it in the cookie.
- **A read of sync is closed to a guest** until its method says `#[ForGuests]`: [who may](https://github.com/EugeneErg/sync#who-may).
- **[The check](#the-check) tells** a right that cannot be made, and one of another module that is not shared.
- **Whether a record is his is not a right**: take his records only, by the query.

There is no table of roles: where they are kept is up to you.

## HTTP

```php
// public/index.php
require __DIR__ . '/../vendor/autoload.php';

(require __DIR__ . '/../app.php')->serve(new Environment(getenv()));
```

`serve()` reads the request, answers it and writes the answer. `http()` gives the same application as a handler of PSR-15: for the tests, for a server that lives long, and for a place inside of another application.

**`sync()`** names the classes with the attributes of [sync](https://github.com/EugeneErg/sync). They are answered under `/sync/`, whatever module they are of.

**`route()`** is for what does not go through sync: a webhook, a file, a page. The last argument says who may open the address and cannot be left out; `new ForEveryone()` says aloud that all may. See [router](https://github.com/EugeneErg/router).

**`routes()`** takes many of them with one access. Who may open an address divides them better than anything else, so give each kind a file:

```php
$module->routes(new ForEveryone(), new GuestRoutes());
$module->routes(SignedIn::class, new UserRoutes());
$module->routes(AdminOnly::class, new AdminRoutes());

final readonly class UserRoutes implements RouteGroup
{
    public function define(Group $routes): void
    {
        $routes->get('/export', Export::class);
        $routes->post('/avatar', SaveAvatar::class);
    }
}
```

### The input

A class says where every field is and what it may be, by the attributes of [assert-http](https://github.com/EugeneErg/assert-http) and [Assert](https://github.com/EugeneErg/assert):

```php
final readonly class PayOrder
{
    public function __construct(#[Path] public string $order, #[Positive] public int $sum) {}
}

final readonly class Pay implements RequestHandlerInterface
{
    public function __construct(private Requests $requests, private ResponseFactoryInterface $responses) {}

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $input = $this->requests->read($request, PayOrder::class);   // or the client gets 422 with its fields
        // ...
    }
}
```

`Requests` and the factories of PSR-17 come from `Http\WebModule`.

### Errors

All of them are answered in one format, `application/problem+json` of RFC 9457:

| What happened | The answer |
| --- | --- |
| no such address, another method, closed | 404, 405, 401 or 403 |
| the input breaks the rules, or cannot be read | 422 with the fields, or 400 |
| an exception that is a `Failure` of assert-http, as `FailureException` with `#[Status(409)]` | its status and its text |
| any other exception | 500 without a word about the reason: that goes to the log |

Your clients expect another format? In a module of yours say `uses(WebModule::class)` and bind a `ProblemWriter`. Only the refusals of the router differ? Bind its `Refusals`.

The log is `LoggerInterface`. Until a module binds it, that is the log of PHP: the exceptions are written with their messages and places, and without the traces, for those hold the arguments.

### The number of a request

Every answer has a header `X-Request-Id`, and every line that was told to the log meanwhile has the same number:

```
[error] It is broken. {"request":"a8d17dae77eedc2efff1d66f9baf2d44"}
```

Show it with an error, and a user who sends it to you has named the line. When the web server gives a number in the same header, that one is taken: `fastcgi_param HTTP_X_REQUEST_ID $request_id;` makes one number for the log of nginx too.

A logger of your own gets the number from `NumberedLog`:

```php
$module->bind(LoggerInterface::class, static fn(RequestNumber $number): LoggerInterface => new NumberedLog(new Logger('shop'), $number));
```

### Slow requests

A request that took longer than a second is told to the log as a warning, one to sync with the names of what it asked for:

```
[warning] slow: POST /sync/read (books, cart) took 2.31 s {"request":"…"}
```

`new WebModule(slowAfter: 0.3)` says otherwise.

### A front on another domain

A page of `https://shop.example` cannot read the answers of `https://api.example`, until the application says that it may:

```php
new App(new WebModule(), new CorsModule(['X-Organization-Id']), ...);
```

```
CORS_ORIGINS="https://shop.example, https://admin.shop.example"
```

- **Where the front is** is decided by who deploys the application, and not by its code: give the module always, and leave `CORS_ORIGINS` out where the front is on the same domain. Then no other site is allowed.
- **The origins** are whole and exact: a scheme, a domain and a port that is not the usual one. A wrong one stops the application, instead of closing it to the front silently.
- **The headers** `Content-Type`, `Authorization`, `Sync-Protocol` and those of [files](#files) may be sent already; name those of your own.
- **Cookies** come from the named sites when the front asks with `credentials: 'include'`. The cookie of [sessions](https://github.com/EugeneErg/sessions) is `SameSite=Lax`, so it comes from `shop.example` to `api.shop.example`, and not to another site: use `SignedIn` there.
- **`CORS_ORIGINS="*"`** opens a public API to every site, without cookies.

It is a rule for browsers only and protects nothing from the others.

### What else may be bound

`Accounts` tells sync who asks: a class of yours, when there is no `SignInModule`. Where sync keeps its journal and marks, `SyncModule` tells.

`Hydrator` and `Limits` may be bound too. Without a `Hydrator` the arguments are checked by their types only; for the rules of Assert bind the one of [assert-sync](https://github.com/EugeneErg/assert-sync): `$module->bind(Hydrator::class, AssertHydrator::class)`. The secret of sync comes from the variable `SYNC_SECRET`, at least 16 bytes.

One process may answer many requests: who asks is never kept in a service, it comes with the request.

## The console

```php
#!/usr/bin/env php
<?php

require __DIR__ . '/vendor/autoload.php';

exit((require __DIR__ . '/app.php')->console(new Environment(getenv()))->run($argv));
```

**`command()`** names the classes with `#[Command]` of [assert-console](https://github.com/EugeneErg/assert-console): the arguments of a command are a class with the rules of Assert. `php console` lists all of them, `php console categories:rebuild --help` tells of one.

The services are made when a command needs them. The list, the help and `check` work without the environment of the application.

| A command of the framework | What it does |
| --- | --- |
| `check` | what `check()` below does; with `--settings` it checks the values of the environment too. The exit code is `1` when something is wrong |
| `migrate` | does the migrations that are not done yet |
| `migrate:status` | tells which are done |
| `migrate:assume <names>...` | writes down as done what the database has already |
| `migrate:settle <name> --done` | tells about a step that was interrupted; `--done=false` to do it again |
| `sync:schema` | writes `sync.schema.json`, see below |
| `uploads:forget` | removes the files that nobody has kept, see [below](#files) |
| `jobs:work [<queues>...]` | does the jobs, see [below](#jobs) |
| `jobs:failed` | tells of the jobs that have failed and wait for you |
| `jobs:retry <ids>...`, `jobs:forget <ids>...` | gives failed jobs their attempts again, or removes them; `--all` for all |

### The schema for the front

`sync:schema` writes [what the server has](https://eugeneerg.github.io/docs/standards/sync/schema): its types, reads and commands with their arguments. Keep the file in the repository beside the code.

- **It writes nothing that breaks a front** made by the file as it was, and tells what does: a field that is gone, a stricter argument. On purpose, say `--accept`.
- **For CI, `sync:schema --check`**: it writes nothing, and its exit code is `1` when the file is behind the code. It needs neither the environment nor the database.
- **With `SyncModule` it is there from the start**, when no module has anything for the front yet: the file has no types then, and CI needs no change later.
- **The words for people** are the first paragraphs of your comments: over a class, a property, a method, or beside the name in `@param`.
- **The types of TypeScript** are made from this file by [the client](https://github.com/EugeneErg/sync-js#types): `npx @eugene-erg/sync sync.schema.json src/server.ts`. A front that uses what is gone does not compile.
- **The rules of the arguments** come from the `Describer` that is bound, or from the `Hydrator`, if it is one. With neither of them bound these are the types of PHP.
- **`--days`** is the same as for `sync:forget`, when it is not 30.

## Signals

The clients ask by themselves every minute. To let them know at once, say what has changed:

```php
public function __construct(private Signals $signals) {}

$this->signals->changed("book:{$id}");     // in a job, a command of the console, an address of its own
```

In a command of sync it is `$context->changed("book:{$id}")`, as always. The names are those of `$context->follow()`. Whoever says it does not know who listens and by what: that is told by the modules, and there may be as many channels as you like.

```php
$module->signals(ToBrowsers::class, ToAnotherServer::class);     // classes with the interface SignalSender
```

- **A channel that has failed** is told to the log, and the others go on.
- **Say it after the transaction.** Whoever hears it reads at once, and would read what was before. Said inside of one, it goes nowhere, and the log tells of it.
- **It is no message to a person**: it has no words, and may be lost. The clients read again by time all the same.

## Files

`UploadsModule` takes files by pieces, and goes on after a break, by [uploads](https://github.com/EugeneErg/uploads):

```php
new App(..., new UploadsModule(new Limits(size: 10 * 1024 * 1024)));
```

```
UPLOADS_FOLDER="/srv/shop/files"
```

A file has come whole, and waits a week for you to keep it. A command of sync is a transaction already, so the file and the row about it are there both, or none of them:

```php
final readonly class AddPhoto
{
    public function __construct(#[KeyOf(AdView::class)] public int $ad, #[File] public string $photo) {}
}

#[Command('addPhoto', rejects: ['not_a_photo' => 'It is no picture.'])]
public function add(AddPhoto $new, Context $context): void
{
    if (!in_array($this->uploads->type($new->photo), FileResponses::IMAGES, true)) {     // by its content, not by what is said of it
        throw new Rejected('not_a_photo', 'It is no picture.');
    }

    $this->uploads->keep($new->photo);
    $this->photos->add($new->ad, $new->photo);
    $context->changed("ad:{$new->ad}");
}
```

The front gives the command with the name it has made for the file, and here it is the id already. While the file has not come, the command waits.

Without sync the file is found by its name, or by the last part of its address:

```php
$file = $this->uploads->ready($user->id, $name) ?? throw new NoSuchFile();

$this->database->transaction(function () use ($file, $ad): void {
    $this->uploads->keep($file);
    $this->photos->add($ad, $file->id);
});
```

`$uploads->drop($id)` is for the transaction that removes the row. To show a file, take `FileResponses` in a handler of your own, for only you know who may see it:

```php
return $this->files->give($request, $photo->file);
```

A phone takes photos of several megabytes. `SmallerCopies` gives one that fits into a square, made when it is asked for first:

```php
$small = $this->copies->of($photo->file, 400) ?? throw new NoSuchPhoto();

return $this->files->give($request, $small);
```

For it `composer require intervention/image`, or bind a `Shrinker` of yours. To strangers give only copies: the file itself may tell where the photo was taken. More: [uploads](https://github.com/EugeneErg/uploads#smaller-copies).

- **Who brings it** is told by the `Accounts` of sync: `SignInModule` has them, and a class of yours must be shared, `$module->share(Accounts::class)`. A guest brings nothing.
- **`UPLOADS_FOLDER`** must not be in the folder that the web server gives out: strangers send what is inside. All the servers of the application see the same one; for another storage bind and share `Bytes`, and there is no need of the variable.
- **`uploads:forget`** removes what nobody has kept in time, and what was dropped: run it every day.

## Jobs

**`jobs()`** names the classes whose methods do the work of the background, with `#[Job]` of [jobs](https://github.com/EugeneErg/jobs). `JobsModule` keeps them in the database of the application.

```php
$module->jobs(Translator::class);
```

```php
public function __construct(private Jobs $jobs) {}

// in the transaction that saves the entry: a command of sync has one already
$this->jobs->add(new TranslateEntry($entry->id, 'en'), key: "{$entry->id}:en");
```

`php console jobs:work` does them. It is there as soon as `JobsModule` is, before the first job. Two ways to keep it going:

- **Supervisor or systemd** run it all the time, and begin it anew when it ends. As many of them as you need: they do not hinder each other. SIGTERM lets the job end first, with `ext-pcntl`. After a new version of the code is laid out, restart them.
- **Cron** runs `php console jobs:work --once --seconds=50` every minute, where nothing may run all the time. `--once` ends when there is nothing to do.

- **`jobs:work mail`** does the jobs of that queue only, so that slow ones do not hold up the rest.
- **A schedule**, `#[Every('0 3 * * *')]`, needs no cron of its own: a worker does it.
- **What has failed for good** is in the log as an error, and in `jobs:failed`.
- The arguments are written by `SimpleSerializer`, or by the `Serializer` you bind.
- `check` tells of a job with a wrong method, two jobs of one name, and a schedule that is not a time.

## Migrations

**`migrations()`** names the changes of the database, [as that library has them](https://github.com/EugeneErg/migrations), in the order they are to be done. All of them stay in the list, the old ones too. The migrations of a module go after those of the modules it uses, for its tables may refer to theirs; so the order of the modules in `new App(...)` does not matter.

They are services: what a migration needs goes to its constructor. They are done over the `Connection` of `DatabaseModule`, or of the module you have instead. The commands `migrate…` are in the console when at least one module has a migration.

## Health

`HealthModule` answers the service that watches the site: `GET /health` is 200 while it works and 503 while it does not. Anybody may open it, so it says no word more. What is wrong is in the log, and here:

```
$ php console health
App\Shop\Post: The post is closed.
```

It exits with 1 then. What is asked:

- **The database** answers, and all the migrations are done.
- **The jobs** do not wait: one that could be taken more than ten minutes ago means that `jobs:work` does not run, or cannot keep up. `new JobsModule(lateAfter: 60)` says otherwise. The jobs that this version of the code does not know do not count.
- **The files** can be written, read and removed.

Jobs that have failed for good do not make the site ill: the console tells of them, and exits with 0.

**`health()`** names a check of your own:

```php
$module->health(PostWorks::class);

final readonly class PostWorks implements HealthCheck
{
    public function __construct(private Post $post) {}

    public function check(): ?string
    {
        $this->post->ping(); // any exception means that the site does not work

        return $this->post->balance() > 100 ? null : 'The money for letters is running out.'; // it works, but look at it
    }
}
```

Name only that without which the site is of no use: a server that answers 503 may be taken out of work. A store of jobs of your own is asked too, when it implements `Jobs\Waiting`.

## The check

In the console it is `php console check`, and in the code:

```php
$report = (require 'app.php')->check();   // in CI: nothing is made, no database is needed

foreach ($report->problems as $problem) {
    echo $problem->text(), PHP_EOL;
}
```

| A mistake | What is told |
| --- | --- |
| No class stands for an interface | `Names: It cannot be built: say which class stands for it.` |
| Two modules offer one class, and nobody binds it | `Both A and B offer it: say by bind() how to make it.` |
| Two modules bind one class | `Both CatalogModule and MarketModule tell how to make it: leave it to one of them.` |
| A service takes an inner class of another module | `Its Offers takes Names, which CatalogModule does not share.` |
| A module takes from one it does not name | `… but does not say uses(CatalogModule).` |
| Modules use each other | `The modules use each other in a circle: CatalogModule → MarketModule → CatalogModule.` |
| A handler or an access is of a wrong class, two routes are for the same requests | `GET /a: X is no …\RequestHandlerInterface.` |
| A class without `#[Command]` or two commands of one name | `Both ImportBooks and ImportFilms are the command import.` |
| Commands of sync with nowhere to remember them | `Journal: It cannot be built: say which class stands for it.` |
| A class asks for the container | `name what it needs in its constructor` |

The values of the settings are checked by `check(new Environment(...))`, and at every `start()`: the application does not start with a wrong one, and tells all of them at once. A binding repeated and a module that is not there do not let it start either.

**The check sees what constructors and closures take.** A call of a static method or `new` of a class of another module it does not see: that is for a tool that reads code, such as deptrac.

## What is promised

From 1.0 only a major version changes this; until then a minor one may, and its description says so:

- **The classes** without `@internal`, their public methods and the names of the parameters. PHPStan tells when you take one that is `@internal`, if you switch `featureToggles: internalTag: true` on. `Definition` is for calling only: it gets new methods in any version, so do not implement it.
- **The ready modules**: the parameters of their constructors, the contracts they share, and those that give way to a binding of yours.
- **The variables of the environment**, their names and meaning.
- **The commands of the console**, their names, options and exit codes. Their words are for people and may change.
- **The addresses** and what goes through them: `/sync`, `/files`, `/sign-in`, `/sign-out`, `/health`, the errors, the header `X-Request-Id`.
- **The data**: a new version brings a migration for the tables it changes, and understands what the old one has written. The columns themselves are not promised: do not read these tables, ask the services.

The texts of the log and of `check` may change in any version.

## Development

```bash
composer check   # code style, PHPStan at the highest level, tests, mutation tests
```

The tests need both PostgreSQL and MySQL: the variables `DATABASE_PGSQL` and `DATABASE_MYSQL`, with `_USER` and `_PASSWORD`, tell where they are. Some of them start several server processes, to see what happens at the same moment.
