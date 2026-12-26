<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use ArrayObject;
use Closure;
use DateTimeImmutable;
use EugeneErg\AssertConsole\MemoryOutput;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Auths\Identity\Identities;
use EugeneErg\Auths\Otp\CodeSenderInterface;
use EugeneErg\Auths\Otp\OtpPolicy;
use EugeneErg\Auths\Proof;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use EugeneErg\Auths\ValueObjects\UserId;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Database\DatabaseModule;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Http\WebModule;
use EugeneErg\Framework\SignIn\SignInModule;
use EugeneErg\Framework\SignInByCode\Addresses;
use EugeneErg\Framework\SignInByCode\CodesByMail;
use EugeneErg\Framework\SignInByCode\SignInByCodeModule;
use EugeneErg\Framework\SignInByCode\Users;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Sync\Database;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\PreparerPdo\Connection;
use EugeneErg\Preparer\Sql;
use EugeneErg\Sessions\Sessions;
use LogicException;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Stringable;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class SignInByCodeTest extends TestCase
{
    /** @var ArrayObject<int, string> */
    private ArrayObject $log;
    private Database $database;
    private Environment $environment;

    #[Override]
    protected function setUp(): void
    {
        $this->log = new ArrayObject();
        $this->on(Driver::PostgreSql);
    }

    #[DataProvider('drivers')]
    public function testACodeLetsInOnce(Driver $driver): void
    {
        $this->on($driver);
        $app = $this->app();
        self::assertSame([], $app->check($this->environment)->problems);
        ['id' => $id, 'code' => $code] = $this->sent($app, 'anna@shop.example');

        self::assertSame(403, $this->post($app, '/sign-in', ['id' => $id, 'code' => $code === '000000' ? '000001' : '000000'])->getStatusCode());

        $answer = $this->post($app, '/sign-in', ['id' => $id, 'code' => $code]);
        [$user, $token] = [self::told($answer, 'user'), self::told($answer, 'token')];
        self::assertSame([200, ''], [$answer->getStatusCode(), $answer->getHeaderLine('Set-Cookie')]);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $user);
        self::assertSame($user, $app->start($this->environment)->get(Sessions::class)->find($token)?->owner);

        $twice = $this->post($app, '/sign-in', ['id' => $id, 'code' => $code]);
        self::assertSame(403, $twice->getStatusCode());
        self::assertStringContainsString('The code is wrong or out of date.', (string) $twice->getBody());

        self::assertSame($user, self::told($this->post($app, '/sign-in', $this->sent($app, ' Anna@Shop.Example ')), 'user'), 'one address is one user');
        self::assertNotSame($user, self::told($this->post($app, '/sign-in', $this->sent($app, 'boris@shop.example')), 'user'));
        self::assertSame(['email', 'email'], $this->database->values('SELECT type FROM auth_identities'));

        $bearer = ['Authorization' => "Bearer {$token}"];
        self::assertSame(204, $this->post($app, '/sign-out', headers: $bearer)->getStatusCode());
        self::assertSame(401, $this->post($app, '/sign-out', headers: $bearer)->getStatusCode());
    }

    /** @return iterable<string, array{Driver}> */
    public static function drivers(): iterable
    {
        yield 'PostgreSQL' => [Driver::PostgreSql];

        yield 'MySQL' => [Driver::MySql];
    }

    /** @param array<string, string> $body */
    #[DataProvider('provideWhatIsSentIsCheckedCases')]
    public function testWhatIsSentIsChecked(string $path, array $body, int $status, string $told): void
    {
        $answer = $this->post($this->app(), $path, $body);

        self::assertSame($status, $answer->getStatusCode());
        self::assertStringContainsString($told, (string) $answer->getBody());
    }

    /** @return iterable<string, array{string, array<string, string>, int, string}> */
    public static function provideWhatIsSentIsCheckedCases(): iterable
    {
        yield 'no address' => ['/sign-in/code', [], 422, '/address'];

        yield 'not an address' => ['/sign-in/code', ['address' => 'nobody'], 422, 'A code cannot be sent there.'];

        yield 'which field it is' => ['/sign-in/code', ['address' => 'nobody'], 422, '"pointer":"/address"'];

        yield 'not a code' => ['/sign-in', ['id' => 'a', 'code' => '12345a'], 422, '/code'];

        yield 'an unknown code' => ['/sign-in', ['id' => 'a', 'code' => '123456'], 403, 'The code is wrong'];
    }

    public function testCodesAreNotSentWithoutEnd(): void
    {
        $app = $this->app();

        for ($sent = 0; $sent < 5; ++$sent) {
            $this->sent($app, 'anna@shop.example');
        }

        $answer = $this->post($app, '/sign-in/code', ['address' => 'ANNA@shop.example']);
        self::assertSame(429, $answer->getStatusCode());
        self::assertStringContainsString('Too many codes were sent there.', (string) $answer->getBody());
    }

    public function testTheTokenMayGoInACookie(): void
    {
        $app = $this->app(new SignInByCodeModule(in: '/in', out: '/out', isByCookie: true));
        $answer = $this->post($app, '/in', $this->sent($app, 'anna@shop.example', '/in'));

        self::assertSame(['user'], array_keys(self::data($answer)), 'a script of the page does not see it');
        self::assertSame(1, preg_match('/^__Host-session=(\w{64});/', $answer->getHeaderLine('Set-Cookie'), $found));

        $cookies = ['__Host-session' => $found[1]];
        self::assertSame(401, $this->post($app, '/out', headers: ['Authorization' => 'Bearer ' . $found[1]])->getStatusCode());
        $out = $this->post($app, '/out', cookies: $cookies);
        self::assertSame(204, $out->getStatusCode());
        self::assertStringStartsWith('__Host-session=; Path=/; Max-Age=0', $out->getHeaderLine('Set-Cookie'));
        self::assertSame(401, $this->post($app, '/out', cookies: $cookies)->getStatusCode());
        self::assertSame('', $this->post($this->app(), '/sign-out')->getHeaderLine('Set-Cookie'));
    }

    #[DataProvider('drivers')]
    public function testTheApplicationHasUsersOfItsOwn(Driver $driver): void
    {
        $this->on($driver);
        $app = $this->withUsers(static function (Proof $proof, Connection $connection): UserId {
            $connection->execute(Sql::statement('INSERT INTO people (name) VALUES (:name)', ['name' => "{$proof->type->value} {$proof->address->value}"]));

            return new UserId('anna');
        }, static fn(UserId $user): bool => $user->value === 'anna');
        $this->database->pdo->exec('CREATE TABLE people (name varchar(100))');

        self::assertSame('anna', self::told($this->post($app, '/sign-in', $this->sent($app, 'a@shop.example')), 'user'));
        self::assertSame('anna', self::told($this->post($app, '/sign-in', $this->sent($app, 'a@shop.example')), 'user'));
        self::assertSame(['email a@shop.example'], $this->database->values('SELECT name FROM people'));
    }

    #[DataProvider('drivers')]
    public function testAUserIsNotLeftWithoutHisAddress(Driver $driver): void
    {
        $this->on($driver);
        $app = $this->withUsers(static function (Proof $proof, Connection $connection): never {
            $connection->execute(Sql::statement("INSERT INTO people (name) VALUES ('anna')"));

            throw new LogicException('Something has broken.');
        });
        $this->database->pdo->exec('CREATE TABLE people (name varchar(100))');
        self::assertSame(500, $this->post($app, '/sign-in', $this->sent($app, 'a@shop.example'))->getStatusCode());
        self::assertContains('Something has broken.', $this->log);
        self::assertSame([], $this->database->values('SELECT name FROM people'));
    }

    #[DataProvider('drivers')]
    public function testOnePersonIsNotRegisteredTwice(Driver $driver): void
    {
        $this->on($driver);
        $another = $this->app()->start($this->environment)->get(Identities::class);
        $app = $this->withUsers(static function (Proof $proof, Connection $connection) use ($another): UserId {
            $connection->execute(Sql::statement("INSERT INTO people (name) VALUES ('second')"));
            $another->attach(new UserId('first'), $proof); // by another request, which is a moment ahead

            return new UserId('second');
        });
        $this->database->pdo->exec('CREATE TABLE people (name varchar(100))');

        self::assertSame('first', self::told($this->post($app, '/sign-in', $this->sent($app, 'a@shop.example')), 'user'));
        self::assertSame([], $this->database->values('SELECT name FROM people'));
    }

    public function testStrangersAndTheBlockedAreNotLetIn(): void
    {
        $closed = $this->withUsers(static fn(): null => null, static fn(): never => throw new LogicException('There is nobody to ask of.'));
        $answer = $this->post($closed, '/sign-in', $this->sent($closed, 'a@shop.example'));
        self::assertSame(403, $answer->getStatusCode());
        self::assertStringContainsString('You cannot sign in here.', (string) $answer->getBody());
        self::assertSame([], $this->database->values('SELECT user_id FROM auth_identities'));

        $blocked = $this->withUsers(static fn(): UserId => new UserId('anna'), static fn(): bool => false);
        self::assertSame(403, $this->post($blocked, '/sign-in', $this->sent($blocked, 'a@shop.example'))->getStatusCode());
        self::assertSame([], $this->database->values('SELECT owner FROM auth_sessions'));
    }

    public function testTheCodesMayGoByAnotherWay(): void
    {
        $sent = new ArrayObject();
        $app = $this->app(new SignInByCodeModule('phone'), static function (Definition $module) use ($sent): void {
            $module->bind(CodeSenderInterface::class, new readonly class ($sent) implements CodeSenderInterface {
                /** @param ArrayObject<int, string> $sent */
                public function __construct(private ArrayObject $sent) {}

                #[Override]
                public function send(ChannelAddress $to, #[SensitiveParameter] string $code, Action $action, DateTimeImmutable $expiresAt): void
                {
                    $this->sent->append("{$to->value} {$code}");
                }
            });
            $module->uses(SignInByCodeModule::class);
            $module->bind(Addresses::class, new class implements Addresses {
                #[Override]
                public function normal(string $written): string
                {
                    return '+' . preg_replace('/\D/', '', $written);
                }
            });
            $module->bind(OtpPolicy::class, ['digits' => 8]);
            $module->share(CodeSenderInterface::class, OtpPolicy::class);
        });
        $this->environment = $this->settings(Driver::PostgreSql, ['CODES_BY' => null]);
        self::assertSame([], $app->check($this->environment)->problems, 'how the codes are sent is not asked for');

        $id = self::told($this->post($app, '/sign-in/code', ['address' => '+371 (26) 000-000']), 'id');
        self::assertSame(1, preg_match('/^\+37126000000 (\d{8})$/D', $sent[0] ?? '', $found));
        self::assertSame(200, $this->post($app, '/sign-in', ['id' => $id, 'code' => $found[1]])->getStatusCode());
        self::assertSame(['phone'], $this->database->values('SELECT type FROM auth_identities'));
    }

    /** @param array<string, null|string> $changed */
    #[DataProvider('provideTheSettingsAreCheckedAtOnceCases')]
    public function testTheSettingsAreCheckedAtOnce(array $changed, string $told): void
    {
        $problems = $this->app(isMigrated: false)->check($this->settings(Driver::PostgreSql, $changed))->problems;

        self::assertCount(1, $problems);
        self::assertStringContainsString($told, $problems[0]->message);
    }

    /** @return iterable<string, array{array<string, null|string>, string}> */
    public static function provideTheSettingsAreCheckedAtOnceCases(): iterable
    {
        yield 'no secret' => [['CODE_SECRET' => null], 'CODE_SECRET'];

        yield 'a short secret' => [['CODE_SECRET' => str_repeat('s', 31)], 'CODE_SECRET must be at least 32 bytes long'];

        yield 'it is not said how to send' => [['CODES_BY' => null], 'CODES_BY'];
    }

    public function testALetterHasTheCode(): void
    {
        $environment = $this->settings(Driver::PostgreSql, ['CODES_BY' => 'mail', 'MAIL_FROM' => 'robot@shop.example']);
        self::assertSame([], $this->app()->check($environment)->problems);
        self::assertEquals(new CodesByMail('robot@shop.example'), $this->app()->start($environment)->get(CodeSenderInterface::class));

        $file = (string) tempnam(sys_get_temp_dir(), 'letter');
        $send = 'require "vendor/autoload.php"; (new ' . CodesByMail::class . '($argv[1] ?: null))->send(new ' . ChannelAddress::class . '("anna@shop.example"), "123456", new ' . Action::class . '("sign-in"), new DateTimeImmutable());';
        $mail = static function (string $command, string $from) use ($send): string {
            exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-d', "sendmail_path={$command}", '-r', $send, $from])) . ' 2>&1', $lines);

            return implode("\n", $lines);
        };

        self::assertSame('', $mail("cat > {$file} #", 'robot@shop.example'));
        $letter = (string) file_get_contents($file);
        self::assertStringContainsString('To: anna@shop.example', $letter);
        self::assertStringContainsString('From: robot@shop.example', $letter);
        self::assertStringContainsString('123456 signs you in.', $letter);
        self::assertSame('', $mail("cat > {$file} #", ''));
        self::assertStringNotContainsString('From:', (string) file_get_contents($file));
        self::assertStringContainsString('The letter with a code was not taken.', $mail('/bin/false', ''));
        unlink($file);
    }

    private function on(Driver $driver): void
    {
        $this->database = new Database($driver);
        $this->database->clear();
        $this->environment = $this->settings($driver);
    }

    /** @param array<string, null|string> $changed */
    private function settings(Driver $driver, array $changed = []): Environment
    {
        $place = 'test' . (int) getenv('TEST_TOKEN');

        return new Environment(array_filter([
            'DATABASE_DSN' => $driver === Driver::MySql ? (string) preg_replace('/dbname=\w+/', "dbname={$place}", $driver->setting()) : "{$driver->setting()};options=--search_path={$place}",
            'DATABASE_USER' => $driver->setting('_USER'),
            'DATABASE_PASSWORD' => $driver->setting('_PASSWORD'),
            'SYNC_SECRET' => '0123456789abcdef',
            'CODE_SECRET' => str_repeat('s', 32),
            'CODES_BY' => 'log',
            ...$changed,
        ], is_string(...)));
    }

    /** @param null|Closure(Definition): void $more */
    private function app(SignInByCodeModule $module = new SignInByCodeModule(), ?Closure $more = null, bool $isMigrated = true): App
    {
        $log = new class ($this->log) extends AbstractLogger {
            /** @param ArrayObject<int, string> $log */
            public function __construct(private readonly ArrayObject $log) {}

            #[Override]
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->log->append((string) $message);
            }
        };
        $app = new App(
            new DatabaseModule(),
            new WebModule(),
            new SignInModule(),
            $module,
            new SharedModule(static function (Definition $module) use ($log): void {
                $module->bind(LoggerInterface::class, $log);
                $module->share(LoggerInterface::class);
            }),
            new MarketModule($more),
        );

        if ($isMigrated) {
            self::assertSame([], $app->check($this->environment)->problems);
            self::assertSame(0, $app->console($this->environment, new MemoryOutput())->run(['console', 'migrate']));
        }

        return $app;
    }

    /**
     * @param Closure(Proof, Connection): ?UserId $register
     * @param null|Closure(UserId): bool          $mayEnter
     */
    private function withUsers(Closure $register, ?Closure $mayEnter = null): App
    {
        return $this->app(more: static function (Definition $module) use ($register, $mayEnter): void {
            $module->uses(SignInByCodeModule::class);
            $module->bind(Users::class, static fn(Connection $connection): Users => new readonly class ($connection, $register, $mayEnter) implements Users {
                /**
                 * @param Closure(Proof, Connection): ?UserId $register
                 * @param null|Closure(UserId): bool          $mayEnter
                 */
                public function __construct(private Connection $connection, private Closure $register, private ?Closure $mayEnter) {}

                #[Override]
                public function register(Proof $proof): ?UserId
                {
                    return ($this->register)($proof, $this->connection);
                }

                #[Override]
                public function mayEnter(UserId $user): bool
                {
                    return $this->mayEnter === null || ($this->mayEnter)($user);
                }
            });
        });
    }

    /** @return array{id: string, code: string} */
    private function sent(App $app, string $address, string $in = '/sign-in'): array
    {
        $answer = $this->post($app, "{$in}/code", ['address' => $address]);
        self::assertSame(200, $answer->getStatusCode(), (string) $answer->getBody());
        $lines = $this->log->getArrayCopy();
        self::assertSame(1, preg_match('/^The code for (\S+) is (\d{6})\.$/D', (string) end($lines), $found));
        self::assertSame(strtolower(trim($address)), $found[1]);

        return ['id' => self::told($answer, 'id'), 'code' => $found[2]];
    }

    /**
     * @param array<string, string> $body
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     */
    private function post(App $app, string $path, array $body = [], array $headers = [], array $cookies = []): ResponseInterface
    {
        $request = new ServerRequest('POST', $path, ['Content-Type' => 'application/json', ...$headers], (string) json_encode((object) $body));

        return $app->http($this->environment)->handle($request->withCookieParams($cookies));
    }

    private static function told(ResponseInterface $response, string $field): string
    {
        $value = self::data($response)[$field] ?? null;
        self::assertIsString($value, (string) $response->getBody());

        return $value;
    }

    /** @return array<mixed> */
    private static function data(ResponseInterface $response): array
    {
        $data = json_decode((string) $response->getBody(), true);
        self::assertIsArray($data, (string) $response->getBody());

        return $data;
    }
}
