<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use EugeneErg\AssertContainer\Container;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Http\SlowRequests;
use EugeneErg\Framework\Http\Watch;
use EugeneErg\Framework\Http\WebModule;
use EugeneErg\Framework\NumberedLog;
use EugeneErg\Framework\RequestNumber;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class WatchTest extends TestCase
{
    public function testTheNumberIsInTheAnswerAndInTheLog(): void
    {
        $log = self::log();
        $number = new RequestNumber();
        $numbered = new NumberedLog($log, $number);
        $watch = self::watch($log, $number, static function () use ($numbered): ResponseInterface {
            $numbered->info('inside', ['a' => 1]);
            $numbered->info('its own', ['request' => 'mine']);

            return new Response(200, ['X-Request-Id' => 'another']);
        });

        $first = $watch->handle(new ServerRequest('GET', '/'))->getHeader('X-Request-Id');
        $second = $watch->handle(new ServerRequest('GET', '/'))->getHeader('X-Request-Id');
        $numbered->info('outside', ['a' => 1]);

        self::assertCount(1, $first);
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/D', $first[0] ?? '');
        self::assertNotSame($first, $second);
        self::assertSame([
            ['info', 'inside', ['a' => 1, 'request' => $first[0] ?? null]],
            ['info', 'its own', ['request' => 'mine']],
            ['info', 'inside', ['a' => 1, 'request' => $second[0] ?? null]],
            ['info', 'its own', ['request' => 'mine']],
            ['info', 'outside', ['a' => 1]],
        ], $log->told);
    }

    public function testTheNumberEndsWithABrokenRequestToo(): void
    {
        $number = new RequestNumber();
        $watch = self::watch(self::log(), $number, static fn() => throw new RuntimeException('It is broken.'));

        try {
            $watch->handle(new ServerRequest('GET', '/'));
            self::fail('It is not told.');
        } catch (RuntimeException $exception) {
            self::assertSame('It is broken.', $exception->getMessage());
        }

        self::assertNull($number->current());
    }

    #[DataProvider('provideTheWebServerMayGiveTheNumberCases')]
    public function testTheWebServerMayGiveTheNumber(string $given, bool $isTaken): void
    {
        $answer = self::watch(self::log(), new RequestNumber(), static fn() => new Response())->handle(new ServerRequest('GET', '/', ['X-Request-Id' => $given]));

        self::assertSame($isTaken, $answer->getHeaderLine('X-Request-Id') === $given);
        self::assertGreaterThanOrEqual(16, \strlen($answer->getHeaderLine('X-Request-Id')));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function provideTheWebServerMayGiveTheNumberCases(): iterable
    {
        yield 'of nginx' => ['9f86d081884c7d659a2feaa0c55ad015', true];

        yield 'a UUID' => ['0190a3c4-5b6d-7e8f-9a0b-1c2d3e4f5a6b', true];

        yield 'short' => ['123456789012345', false];

        yield 'the shortest' => ['1234567890123456', true];

        yield 'the longest' => [str_repeat('a', 64), true];

        yield 'long' => [str_repeat('a', 65), false];

        yield 'not plain before' => ['<b>1234567890123456', false];

        yield 'not plain after' => ['1234567890123456<b>', false];
    }

    #[DataProvider('provideASlowRequestIsToldCases')]
    public function testASlowRequestIsTold(string $expected, ServerRequest $request, int $status = 200): void
    {
        $log = self::log();
        self::watch($log, new RequestNumber(), static fn() => new Response($status), -1.0)->handle($request);

        self::assertSame([['warning', "slow: {$expected} took 0.00 s", []]], $log->told);
    }

    /** @return iterable<string, array{0: string, 1: ServerRequest, 2?: int}> */
    public static function provideASlowRequestIsToldCases(): iterable
    {
        yield 'an address, without its secrets' => ['GET /export', new ServerRequest('GET', '/export?token=secret', [], '{"reads":{"a":{"name":"books"}}}')];

        yield 'reads' => ['POST /sync/read (books, cart)', new ServerRequest('POST', '/sync/read', [], '{"reads":{"a":{"name":"books"},"b":{"name":"cart"},"c":{"name":"books"}}}')];

        yield 'commands' => ['POST /sync/commands (add, buy)', new ServerRequest('POST', '/sync/commands', [], '{"commands":[{"name":"add"},{"name":"buy"}],"reads":7}')];

        yield 'commands with reads' => ['POST /sync/commands (books, add)', new ServerRequest('POST', '/sync/commands', [], '{"commands":[{"name":"add"}],"reads":{"a":{"name":"books"}}}')];

        yield 'what is no name' => ['POST /sync/read (a?b)', new ServerRequest('POST', '/sync/read', [], '{"reads":[5,{},{"name":[]},{"name":"a\nb"}]}')];

        yield 'long names' => ['POST /sync/read (' . str_repeat('a', 200) . ')', new ServerRequest('POST', '/sync/read', [], '{"reads":[{"name":"' . str_repeat('a', 201) . '"}]}')];

        yield 'no object' => ['POST /sync/read ()', new ServerRequest('POST', '/sync/read', [], '5')];

        yield 'refused by sync' => ['POST /sync/read', new ServerRequest('POST', '/sync/read', [], '{"reads":{"a":{"name":"books"}}}'), 413];
    }

    public function testHowLongIsLong(): void
    {
        $log = self::log();
        $sleep = static function (): ResponseInterface {
            usleep(60_000);

            return new Response();
        };
        self::watch($log, new RequestNumber(), $sleep, 0.05)->handle(new ServerRequest('GET', '/slow'));
        self::watch($log, new RequestNumber(), $sleep, 30.0)->handle(new ServerRequest('GET', '/quick'));

        self::assertCount(1, $log->told);
        self::assertMatchesRegularExpression('~^slow: GET /slow took 0\.(0[6-9]|[1-9]\d) s$~D', $log->told[0][1]);
        self::assertSame(1.0, (new SlowRequests())->after);
    }

    public function testTheApplicationTellsHowLongIsLong(): void
    {
        $log = self::log();
        $market = new MarketModule(static function (Definition $module) use ($log): void {
            $module->bind(LoggerInterface::class, static fn(RequestNumber $number): LoggerInterface => new NumberedLog($log, $number));
        });
        $request = new ServerRequest('GET', '/nothing');
        self::assertSame([], (new App(new WebModule(), $market))->check()->problems);

        (new App(new WebModule(), $market))->http(new Environment([]))->handle($request);
        self::assertSame([], $log->told);

        $answer = (new App(new WebModule(slowAfter: -1.0), $market))->http(new Environment([]))->handle($request);
        self::assertSame([['request' => $answer->getHeaderLine('X-Request-Id')]], array_column($log->told, 2));
    }

    /** @param Closure(): ResponseInterface $answer */
    private static function watch(LoggerInterface $log, RequestNumber $number, Closure $answer, float $after = 5.0): Watch
    {
        return new Watch(
            new class ($answer) implements RequestHandlerInterface {
                /** @param Closure(): ResponseInterface $answer */
                public function __construct(private readonly Closure $answer) {}

                #[Override]
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return ($this->answer)();
                }
            },
            new Container([LoggerInterface::class => $log, RequestNumber::class => $number, SlowRequests::class => ['after' => $after]]),
        );
    }

    /** @return LoggerInterface&object{told: list<array{mixed, string, array<mixed>}>} */
    private static function log(): LoggerInterface
    {
        return new class extends AbstractLogger {
            /** @var list<array{mixed, string, array<mixed>}> */
            public array $told = [];

            /** @param mixed $level */
            #[Override]
            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->told[] = [$level, (string) $message, $context];
            }
        };
    }
}
