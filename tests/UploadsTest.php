<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use EugeneErg\AssertConsole\MemoryOutput;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Cors\CorsModule;
use EugeneErg\Framework\Database\DatabaseModule;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Http\WebModule;
use EugeneErg\Framework\Module;
use EugeneErg\Framework\Sync\SyncModule;
use EugeneErg\Framework\Tests\Shop\Market\MarketModule;
use EugeneErg\Framework\Tests\Shop\Shared\Album;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Shop\Shared\Users;
use EugeneErg\Framework\Tests\Shop\Shared\Watch;
use EugeneErg\Framework\Tests\Sync\Database as SyncDatabase;
use EugeneErg\Framework\Tests\Sync\Driver;
use EugeneErg\Framework\Uploads\UploadsModule;
use EugeneErg\Framework\Uploads\AccountOwners;
use EugeneErg\Sync\Contracts\Accounts;
use EugeneErg\Sync\Contracts\Files;
use EugeneErg\Sync\Contracts\Unauthenticated;
use EugeneErg\Sync\Testing\Front;
use EugeneErg\Uploads\Contracts\Bytes;
use EugeneErg\Uploads\Disk;
use EugeneErg\Uploads\Limits;
use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\ServerRequest;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class UploadsTest extends TestCase
{
    private const array PIECE = ['Content-Type' => 'application/offset+octet-stream'];

    private string $folder;
    private SyncDatabase $database;

    #[Override]
    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/framework-' . bin2hex(random_bytes(8));
        $this->database = new SyncDatabase(Driver::PostgreSql);
        $this->database->clear();
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ([...$this->files(), ...(array) glob("{$this->folder}/*"), $this->folder] as $path) {
            is_dir((string) $path) ? rmdir((string) $path) : (file_exists((string) $path) && unlink((string) $path));
        }
    }

    public function testAFileIsBroughtAndKept(): void
    {
        $app = self::app(new UploadsModule());
        self::assertSame([], $app->check($this->environment())->problems);
        self::assertSame(['sync:tables', 'uploads:table', 'Done.'], $this->told($app, 'migrate'));

        $begun = $this->ask($app, 'POST', '/files', ['Upload-Length' => '6', 'Upload-Metadata' => 'name Y2F0']);
        $address = $begun->getHeaderLine('Location');
        self::assertSame(201, $begun->getStatusCode());
        self::assertSame([$address], $this->database->values("SELECT concat('/files/', id) FROM uploads"));

        self::assertSame(204, $this->ask($app, 'PATCH', $address, [...self::PIECE, 'Upload-Offset' => '0'], 'one')->getStatusCode());
        self::assertSame('3', $this->ask($app, 'HEAD', $address)->getHeaderLine('Upload-Offset'));
        self::assertSame(204, $this->ask($app, 'POST', $address, [...self::PIECE, 'Upload-Offset' => '3', 'X-HTTP-Method-Override' => 'PATCH'], 'two')->getStatusCode());
        self::assertSame(404, $this->ask($app, 'HEAD', $address, ['User' => 'boris'])->getStatusCode());

        $uploads = $app->start($this->environment())->get(Album::class)->uploads;
        $file = $uploads->ready('anna', 'cat');
        self::assertNotNull($file);
        $uploads->keep($file);
        self::assertSame('onetwo', stream_get_contents($uploads->open($file->id)));
        self::assertSame(["{$this->folder}/" . substr($file->id, 0, 2) . "/{$file->id}"], $this->files());
    }

    public function testACommandOfSyncKeepsTheFileOfItsUser(): void
    {
        $app = self::app(new UploadsModule());
        $this->told($app, 'migrate');
        $anna = $this->front($app, 'anna');
        $photo = $anna->file('meow');
        $id = $anna->run('addPhoto', ['photo' => $photo])->result;

        self::assertSame([$id], $this->database->values('SELECT id FROM uploads WHERE expires_at IS NULL'));
        self::assertStringEqualsFile($this->files()[0] ?? '', 'meow');

        $second = $anna->file('meow');
        self::assertSame('not_a_photo', $anna->refusal('addPhoto', ['photo' => $second, 'type' => 'image/png'])->reason);
        self::assertSame([1], $this->database->values('SELECT count(*) FROM uploads WHERE expires_at IS NULL'), 'what was refused is not kept');

        $this->expectExceptionMessage("The file {$second} is not here: bring it first.");
        $this->front($app, 'boris')->run('addPhoto', ['photo' => $second]);
    }

    public function testAPhotoHasASmallerCopy(): void
    {
        $app = self::app(new UploadsModule());
        $this->told($app, 'migrate');
        $image = imagecreatetruecolor(80, 40);
        self::assertNotFalse($image);
        ob_start();
        imagepng($image);
        $name = $this->front($app, 'anna')->file((string) ob_get_clean());
        $album = $app->start($this->environment())->get(Album::class);
        $photo = $album->uploads->ready('anna', $name)->id ?? '';
        $copy = $album->copies->of($photo, 20) ?? '';

        self::assertSame('image/webp', $album->uploads->type($copy));
        self::assertSame($copy, $album->copies->of($photo, 20));
        self::assertCount(2, $this->files());
    }

    public function testAnotherStorageNeedsNoFolder(): void
    {
        $elsewhere = "{$this->folder}/elsewhere";
        $app = self::app(new UploadsModule(), new MarketModule(static function (Definition $module) use ($elsewhere): void {
            $module->bind(Bytes::class, new Disk($elsewhere));
            $module->share(Bytes::class);
        }));
        $environment = $this->environment(['UPLOADS_FOLDER' => null]);
        self::assertSame([], $app->check($environment)->problems);
        $app->console($environment, new MemoryOutput())->run(['console', 'migrate']);
        $photo = (new Front($app->http($environment), new Psr17Factory(), ['User' => 'anna']))->file('meow');
        $id = $app->start($environment)->get(Album::class)->uploads->ready('anna', $photo)->id ?? '';
        $file = "{$elsewhere}/" . substr($id, 0, 2) . "/{$id}";
        self::assertStringEqualsFile($file, 'meow');

        unlink($file);
        rmdir(\dirname($file));

        $this->expectExceptionMessage('UPLOADS_FOLDER');
        self::app(new UploadsModule())->start($environment);
    }

    public function testNobodyTakesTheFilesOfTheCommands(): void
    {
        $problems = self::app()->check($this->environment())->problems;

        self::assertStringContainsString(Files::class, Problem::texts($problems));
    }

    public function testAGuestBringsNothing(): void
    {
        $app = self::app(new UploadsModule());

        self::assertSame(401, $this->ask($app, 'POST', '/files', ['User' => '', 'Upload-Length' => '6'])->getStatusCode());

        $refusing = new readonly class implements Accounts {
            #[Override]
            public function current(ServerRequestInterface $request): never
            {
                throw new Unauthenticated();
            }
        };
        self::assertNull((new AccountOwners($refusing))->of(new ServerRequest('POST', '/files')));
    }

    public function testWhatNobodyHasKeptIsRemoved(): void
    {
        $app = self::app(new UploadsModule());
        $this->told($app, 'migrate');
        $id = basename($this->ask($app, 'POST', '/files', [...self::PIECE, 'Upload-Length' => '3'], 'one')->getHeaderLine('Location'));
        self::assertSame(['Files: 0.'], $this->told($app, 'uploads:forget'));

        $this->database->pdo->exec("UPDATE uploads SET expires_at = '2026-01-01'");
        self::assertSame(204, $this->ask($app, 'OPTIONS', "/files/{$id}")->getStatusCode());
        self::assertSame(['Files: 1.'], $this->told($app, 'uploads:forget'));
        self::assertSame([], $this->files());
    }

    public function testTheLimitsAndTheAddressAreOfTheApplication(): void
    {
        $app = self::app(new UploadsModule(new Limits(size: 5), '/api/photos'));
        $this->told($app, 'migrate');

        self::assertSame('5', $this->ask($app, 'OPTIONS', '/api/photos')->getHeaderLine('Tus-Max-Size'));
        self::assertSame(413, $this->ask($app, 'POST', '/api/photos', ['Upload-Length' => '6'])->getStatusCode());
        $address = $this->ask($app, 'POST', '/api/photos', ['Upload-Length' => '5'])->getHeaderLine('Location');
        self::assertStringStartsWith('/api/photos/', $address);
        self::assertSame(204, $this->ask($app, 'DELETE', $address)->getStatusCode());
    }

    public function testAPageOfAnotherDomainBringsAFile(): void
    {
        $app = self::app(new UploadsModule(), new CorsModule());
        $asked = $this->ask($app, 'OPTIONS', '/files/' . md5('a'), ['Origin' => 'https://shop.example', 'Access-Control-Request-Method' => 'PATCH', 'Access-Control-Request-Headers' => 'authorization,content-type,tus-resumable,upload-offset,upload-length,upload-metadata,x-http-method-override']);
        self::assertSame(204, $asked->getStatusCode());
        self::assertStringContainsString('Upload-Offset', $asked->getHeaderLine('Access-Control-Allow-Headers'));

        $answer = $this->ask($app, 'POST', '/files', ['Origin' => 'https://shop.example', 'User' => '']);
        self::assertSame('Location, Tus-Resumable, Upload-Offset, Upload-Length, Upload-Expires, X-Request-Id', $answer->getHeaderLine('Access-Control-Expose-Headers'));
    }

    private static function app(Module ...$more): App
    {
        return new App(
            new DatabaseModule(),
            new WebModule(),
            new SyncModule(),
            new SharedModule(static function (Definition $module): void {
                $module->sync(Album::class);
                $module->bind(Accounts::class, Users::class);
                $module->bind(ClockInterface::class, Watch::class);
                $module->share(Accounts::class, ClockInterface::class);
            }),
            ...$more,
        );
    }

    /** @param array<string, null|string> $changed */
    private function environment(array $changed = []): Environment
    {
        $driver = Driver::PostgreSql;

        return new Environment(array_filter([
            'DATABASE_DSN' => "{$driver->setting()};options=--search_path=test" . (int) getenv('TEST_TOKEN'),
            'DATABASE_USER' => $driver->setting('_USER'),
            'DATABASE_PASSWORD' => $driver->setting('_PASSWORD'),
            'SYNC_SECRET' => '0123456789abcdef',
            'UPLOADS_FOLDER' => $this->folder,
            'CORS_ORIGINS' => 'https://shop.example',
            ...$changed,
        ], is_string(...)));
    }

    private function front(App $app, string $user): Front
    {
        return new Front($app->http($this->environment()), new Psr17Factory(), ['User' => $user]);
    }

    /** @param array<string, string> $headers */
    private function ask(App $app, string $method, string $path, array $headers = [], string $body = ''): ResponseInterface
    {
        return $app->http($this->environment())->handle(new ServerRequest($method, $path, [...['Tus-Resumable' => '1.0.0', 'User' => 'anna'], ...$headers], $body));
    }

    /** @return list<string> */
    private function told(App $app, string ...$words): array
    {
        $output = new MemoryOutput();
        $app->console($this->environment(), $output)->run(['console', ...array_values($words)]);

        return [...$output->errors(), ...$output->lines()];
    }

    /** @return list<string> */
    private function files(): array
    {
        $files = glob("{$this->folder}/*/*");

        return $files === false ? [] : $files;
    }
}
