<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use EugeneErg\AssertContainer\Problem as Wiring;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Cors\CorsModule;
use EugeneErg\Framework\Cors\CorsSettings;
use EugeneErg\Framework\Http\WebModule;
use EugeneErg\Framework\Module;
use EugeneErg\Framework\WrongApplication;
use EugeneErg\Router\ForEveryone;
use InvalidArgumentException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class CorsTest extends TestCase
{
    private const string SHOP = 'https://shop.example';

    public function testAPageOfANamedSiteReadsTheAnswer(): void
    {
        $answer = self::ask('GET', '/here', ['Origin' => self::SHOP]);

        self::assertSame([200, 'here'], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame(['Access-Control-Allow-Origin' => [self::SHOP], 'Access-Control-Allow-Credentials' => ['true'], 'Access-Control-Expose-Headers' => ['Location, Tus-Resumable, Upload-Offset, Upload-Length, Upload-Expires, X-Request-Id']], self::permissions($answer));
        self::assertSame(['Accept', 'Origin'], $answer->getHeader('Vary'), 'what the handler says stays');
    }

    /** @param array<string, string> $headers */
    #[DataProvider('provideNobodyElseReadsItCases')]
    public function testNobodyElseReadsIt(array $headers): void
    {
        $answer = self::ask('GET', '/here', $headers);

        self::assertSame(200, $answer->getStatusCode(), 'CORS closes nothing: it is the browser that keeps the answer from the page');
        self::assertSame([], self::permissions($answer));
        self::assertSame(['Accept', 'Origin'], $answer->getHeader('Vary'));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function provideNobodyElseReadsItCases(): iterable
    {
        yield 'no browser' => [[]];

        yield 'another site' => [['Origin' => 'https://evil.example']];

        yield 'another scheme' => [['Origin' => 'http://shop.example']];

        yield 'a name that begins so' => [['Origin' => 'https://shop.example.evil.example']];
    }

    public function testAnErrorIsReadToo(): void
    {
        $answer = self::ask('GET', '/nothing', ['Origin' => 'http://localhost:3000']);

        self::assertSame(404, $answer->getStatusCode());
        self::assertSame(['http://localhost:3000'], $answer->getHeader('Access-Control-Allow-Origin'));
    }

    public function testABrowserAsksFirst(): void
    {
        $answer = self::ask('OPTIONS', '/here', ['Origin' => self::SHOP, 'Access-Control-Request-Method' => 'PUT', 'Access-Control-Request-Headers' => 'content-type,authorization,sync-protocol,x-organization-id']);

        self::assertSame([204, ''], [$answer->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame([
            'Access-Control-Allow-Origin' => [self::SHOP],
            'Access-Control-Allow-Credentials' => ['true'],
            'Access-Control-Expose-Headers' => ['Location, Tus-Resumable, Upload-Offset, Upload-Length, Upload-Expires, X-Request-Id'],
            'Access-Control-Allow-Methods' => ['GET, HEAD, POST, PUT, PATCH, DELETE'],
            'Access-Control-Allow-Headers' => ['Content-Type, Authorization, Sync-Protocol, Tus-Resumable, Upload-Length, Upload-Metadata, Upload-Offset, X-HTTP-Method-Override, X-Organization-Id'],
            'Access-Control-Max-Age' => ['600'],
        ], self::permissions($answer));
        self::assertSame(['Origin'], $answer->getHeader('Vary'));
    }

    public function testAHeaderNobodyNamedIsNotAllowed(): void
    {
        $answer = self::ask('OPTIONS', '/here', ['Origin' => self::SHOP, 'Access-Control-Request-Method' => 'PUT', 'Access-Control-Request-Headers' => 'x-other']);

        self::assertFalse($answer->hasHeader('Access-Control-Allow-Headers'));
    }

    public function testOptionsMayBeAnAddress(): void
    {
        self::assertSame([200, 'here'], [($answer = self::ask('OPTIONS', '/here'))->getStatusCode(), (string) $answer->getBody()]);
        self::assertSame(404, self::ask('OPTIONS', '/nothing', ['Origin' => self::SHOP])->getStatusCode());
        self::assertSame(200, self::ask('GET', '/here', ['Access-Control-Request-Method' => 'PUT'])->getStatusCode());
    }

    public function testAPublicApiIsForAllButWithoutCookies(): void
    {
        $answer = self::ask('GET', '/here', ['Origin' => 'https://any.example'], '*');

        self::assertSame(['Access-Control-Allow-Origin' => ['https://any.example'], 'Access-Control-Allow-Credentials' => ['false'], 'Access-Control-Expose-Headers' => ['Location, Tus-Resumable, Upload-Offset, Upload-Length, Upload-Expires, X-Request-Id']], self::permissions($answer));
    }

    /** @param array<string, string> $environment */
    #[DataProvider('provideWithoutOriginsNobodyIsAllowedCases')]
    public function testWithoutOriginsNobodyIsAllowed(array $environment): void
    {
        $entry = (new App(new WebModule(), new CorsModule(), self::site()))->http(new Environment($environment));
        $answer = $entry->handle(new ServerRequest('GET', '/here', ['Origin' => self::SHOP]));

        self::assertSame([200, [], ['Accept']], [$answer->getStatusCode(), self::permissions($answer), $answer->getHeader('Vary')]);
        self::assertSame(404, $entry->handle(new ServerRequest('OPTIONS', '/nothing', ['Origin' => self::SHOP, 'Access-Control-Request-Method' => 'GET']))->getStatusCode());
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function provideWithoutOriginsNobodyIsAllowedCases(): iterable
    {
        yield 'not said' => [[]];

        yield 'left empty' => [['CORS_ORIGINS' => '']];

        yield 'only spaces' => [['CORS_ORIGINS' => ' ']];
    }

    public function testWithoutTheModuleNothingIsAllowed(): void
    {
        $answer = (new App(new WebModule(), self::site()))->http(new Environment([]))->handle(new ServerRequest('GET', '/here', ['Origin' => self::SHOP]));

        self::assertSame([[], ['Accept']], [self::permissions($answer), $answer->getHeader('Vary')]);
    }

    #[DataProvider('provideAnOriginIsExactCases')]
    public function testAnOriginIsExact(string $origins, string $wrong): void
    {
        $this->expectExceptionObject(new InvalidArgumentException("CORS_ORIGINS: \"{$wrong}\" is no origin. A browser names it as \"https://shop.example\": in lower case, without a path and a slash at the end."));

        new CorsSettings($origins);
    }

    /** @return iterable<string, array{string, string}> */
    public static function provideAnOriginIsExactCases(): iterable
    {
        yield 'a slash' => ['https://shop.example/', 'https://shop.example/'];

        yield 'no scheme' => ['shop.example', 'shop.example'];

        yield 'something before it' => ['see https://shop.example', 'see https://shop.example'];

        yield 'upper case' => ['https://Shop.example', 'https://Shop.example'];

        yield 'a comma too many' => ['https://shop.example,', ''];

        yield 'all and one more' => ['https://shop.example, *', '*'];

        yield 'all under a domain' => ['https://*.example', 'https://*.example'];
    }

    public function testOriginsOfAllKinds(): void
    {
        self::assertSame(['https://shop.example', 'http://localhost:3000', 'http://[::1]:8080', 'http://127.0.0.1'], (new CorsSettings(' https://shop.example,http://localhost:3000 , http://[::1]:8080,http://127.0.0.1'))->list);
    }

    public function testTheCheckKnowsIt(): void
    {
        $text = static fn(Wiring $problem): string => $problem->text();
        $app = new App(new WebModule(), new CorsModule(), self::site());

        self::assertSame([], array_map($text, $app->check()->problems));
        self::assertSame([], $app->check(new Environment([]))->problems);
        self::assertStringContainsString('ResponseFactoryInterface', implode("\n", array_map($text, (new App(new CorsModule()))->check()->problems)), 'nobody makes the answers');

        $this->expectException(WrongApplication::class);
        $app->http(new Environment(['CORS_ORIGINS' => 'shop.example']));
    }

    /** @param array<string, string> $headers */
    private static function ask(string $method, string $path, array $headers = [], string $origins = self::SHOP . ', http://localhost:3000'): ResponseInterface
    {
        return (new App(new WebModule(), new CorsModule(['X-Organization-Id']), self::site()))
            ->http(new Environment(['CORS_ORIGINS' => $origins]))
            ->handle(new ServerRequest($method, $path, $headers))
        ;
    }

    /** @return array<string, list<string>> */
    private static function permissions(ResponseInterface $answer): array
    {
        return array_map(array_values(...), array_filter($answer->getHeaders(), static fn(string $name): bool => str_starts_with($name, 'Access-Control-'), ARRAY_FILTER_USE_KEY));
    }

    private static function site(): Module
    {
        return new class implements Module {
            #[Override]
            public function define(Definition $module): void
            {
                $module->route('GET', '/here', Here::class, new ForEveryone());
                $module->route('OPTIONS', '/here', Here::class, new ForEveryone());
            }
        };
    }
}

/**
 * @internal
 */
final readonly class Here implements RequestHandlerInterface
{
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200, ['Vary' => 'Accept'], 'here');
    }
}
