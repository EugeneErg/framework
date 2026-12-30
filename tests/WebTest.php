<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use DomainException;
use EugeneErg\AssertContainer\Problem as Wiring;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\AssertHttp\Problems\Problem;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Database\DatabaseModule;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\ErrorLog;
use EugeneErg\Framework\Http\InvalidRequest;
use EugeneErg\Framework\Http\ProblemWriter;
use EugeneErg\Framework\Http\Site;
use EugeneErg\Framework\Http\WebModule;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Market\OnlyAnna;
use EugeneErg\Framework\Tests\Shop\Market\Till;
use EugeneErg\Router\ForEveryone;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class WebTest extends TestCase
{
    /** @var resource */
    private $log;

    #[DataProvider('provideEveryErrorIsOfOneFormatCases')]
    public function testEveryErrorIsOfOneFormat(string $expected, string $method, string $path, string $body = ''): void
    {
        $this->listen();
        $app = self::app();
        self::assertSame([], array_map(static fn(Wiring $problem): string => $problem->text(), $app->check()->problems));
        $answer = $app->http(new Environment([]))->handle(new ServerRequest($method, $path, ['Content-Type' => 'application/json'], $body));

        self::assertSame($expected, (string) $answer->getBody());
        self::assertSame(json_decode($expected, true)['status'] ?? null, $answer->getStatusCode()); // @phpstan-ignore offsetAccess.nonOffsetAccessible
        self::assertSame([['application/problem+json'], ['no-store']], [$answer->getHeader('Content-Type'), $answer->getHeader('Cache-Control')]);
        self::assertSame('', $this->told(), 'the client is wrong, and not the server');
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string, 3?: string}> */
    public static function provideEveryErrorIsOfOneFormatCases(): iterable
    {
        yield 'no such address' => ['{"title":"Not Found","status":404,"type":"about:blank"}', 'GET', '/nothing'];

        yield 'another method' => ['{"title":"Method Not Allowed","status":405,"type":"about:blank"}', 'GET', '/till/book'];

        yield 'closed' => ['{"title":"Forbidden","status":403,"type":"about:blank"}', 'GET', '/closed'];

        yield 'a wrong field' => [
            '{"title":"Unprocessable Content","status":422,"type":"about:blank","detail":"The request breaks the rules of its fields.","errors":[{"in":"body","pointer":"/sum","code":"greaterThan","detail":"sum must be greater than 0"}]}',
            'POST', '/till/book', '{"sum":0}',
        ];

        yield 'not JSON' => ['{"title":"Bad Request","status":400,"type":"about:blank","detail":"Not JSON: Syntax error"}', 'POST', '/till/book', '{'];

        yield 'a failure with a status' => ['{"title":"Not Found","status":404,"type":"about:blank","detail":"There is no 404."}', 'POST', '/till/book', '{"sum":404}'];
    }

    public function testWhatIsRight(): void
    {
        $entry = self::app()->http(new Environment([]));

        self::assertSame('book 5', (string) $entry->handle(self::pay(5))->getBody());
        self::assertSame(['POST'], $entry->handle(new ServerRequest('GET', '/till/book'))->getHeader('Allow'));
    }

    public function testTheFailuresAreForTheLogOnly(): void
    {
        $this->listen();
        $answer = self::app()->http(new Environment([]))->handle(self::pay(13));

        self::assertSame([500, '{"title":"Internal Server Error","status":500,"type":"about:blank"}'], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertMatchesRegularExpression('/\[error] It is broken\. {"request":"' . $answer->getHeaderLine('X-Request-Id') . '"}\n  DomainException: It is broken\. at \S+Till\.php:\d+\n  DomainException: No paper\. at \S+Till\.php:\d+\n$/', $this->told());
    }

    public function testAnApplicationMayHaveItsOwnFormatAndLog(): void
    {
        $this->listen();
        $log = new class extends AbstractLogger {
            /** @var list<string> */
            public array $told = [];

            /** @param mixed $level */
            #[Override]
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->told[] = (\is_string($level) ? $level : '') . " {$message} " . (($context['exception'] ?? null) instanceof DomainException ? 'with it' : '');
            }
        };
        $problems = new class implements ProblemWriter {
            #[Override]
            public function write(Problem $problem, ServerRequestInterface $request): ResponseInterface
            {
                return new Response($problem->status, [], "{$request->getUri()->getPath()} {$problem->title}");
            }
        };
        $app = self::app(static function (Definition $module) use ($log, $problems): void {
            $module->bind(LoggerInterface::class, $log);
            $module->bind(ProblemWriter::class, $problems);
        });
        self::assertSame([], array_map(static fn(Wiring $problem): string => $problem->text(), $app->check()->problems));
        $entry = $app->http(new Environment([]));

        self::assertSame('/till/book Internal Server Error', (string) $entry->handle(self::pay(13))->getBody());
        self::assertSame('/nothing Not Found', (string) $entry->handle(new ServerRequest('GET', '/nothing'))->getBody());
        self::assertSame(['error It is broken. with it'], $log->told);
        self::assertSame('', $this->told());
    }

    public function testAVisitorDoesNotLearnWhyTheSiteDoesNotStart(): void
    {
        $this->listen();
        $site = new Site(new App(new WebModule(), new DatabaseModule()), new Environment([]));
        $answer = $site->handle(new ServerRequest('GET', '/'));

        self::assertSame([500, ''], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertMatchesRegularExpression('/\[critical] (\S+DatabaseSettings: DATABASE_DSN must exist) {"request":"' . $answer->getHeaderLine('X-Request-Id') . '"}\n  \S+WrongApplication: \1 at \S+:\d+\n$/', $this->told());
        self::assertSame(200, (new Site(self::app(), new Environment([])))->handle(self::pay(5))->getStatusCode());
    }

    public function testAWrongInputTellsAboutItselfToWhoeverCatchesIt(): void
    {
        self::assertSame('Not JSON.', (new InvalidRequest(new Problem('Bad Request', 400, detail: 'Not JSON.')))->getMessage());
        self::assertSame('Bad Request', (new InvalidRequest(new Problem('Bad Request', 400)))->getMessage());
    }

    public function testTheLogOfPhp(): void
    {
        $this->listen();
        $log = new ErrorLog();
        $log->info('Привет', ['a' => 'б/в', 'bad' => "\xff"]);
        $log->log(5, 'five');

        self::assertMatchesRegularExpression('#\[info] Привет {"a":"б/в","bad":null}\n.*\[log] five\n$#u', $this->told());

        (new App())->start(new Environment([]))->get(LoggerInterface::class)->info('no request');
        self::assertStringEndsWith("[info] no request\n", $this->told());
    }

    /** @param null|Closure(Definition): void $more */
    private static function app(?Closure $more = null): App
    {
        return new App(new WebModule(), new MarketModule(static function (Definition $module) use ($more): void {
            $module->uses(WebModule::class);
            $module->route('POST', '/till/{goods}', Till::class, new ForEveryone());
            $module->route('GET', '/closed', Till::class, OnlyAnna::class);

            if ($more !== null) {
                $more($module);
            }
        }));
    }

    private static function pay(int $sum): ServerRequest
    {
        return new ServerRequest('POST', '/till/book', ['Content-Type' => 'application/json'], "{\"sum\":{$sum}}");
    }

    /** PHPUnit takes the log to itself when a test starts, so it is taken back inside of the test. */
    private function listen(): void
    {
        $file = tmpfile();
        self::assertIsResource($file);
        $this->log = $file;
        ini_set('error_log', stream_get_meta_data($file)['uri'] ?? '');
    }

    private function told(): string
    {
        return (string) stream_get_contents($this->log, offset: 0);
    }
}
