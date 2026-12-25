<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use Closure;
use EugeneErg\AssertConsole\MemoryOutput;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Database\DatabaseModule;
use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Sync\SyncModule;
use EugeneErg\Framework\Tests\Shop\Shared\SharedModule;
use EugeneErg\Framework\Tests\Sync\Counters;
use EugeneErg\Sync\Attributes\Read;
use EugeneErg\Sync\Contracts\Describer;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Limits;
use EugeneErg\SyncSchema\Document;
use EugeneErg\SyncSchema\InvalidDocument;
use EugeneErg\SyncSchema\JsonSchema;
use EugeneErg\SyncSchema\Reader;
use LogicException;
use Override;
use PHPUnit\Framework\Attributes\CoversNamespace;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[CoversNamespace('EugeneErg\Framework')]
final class SchemaTest extends TestCase
{
    private const string BREAKS = 'This breaks a front that is out there, so nothing is written. If it is on purpose, say --accept.';
    private string $directory;
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/schema' . bin2hex(random_bytes(6));
        $this->file = "{$this->directory}/schema.json";
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        array_map(unlink(...), array_filter([$this->file, "{$this->directory}/sync.schema.json"], is_file(...)));
        rmdir($this->directory);
    }

    /** @throws InvalidDocument */
    public function testTheSchemaIsWrittenWithoutAnEnvironment(): void
    {
        self::assertSame([0, ["{$this->file} is written."], []], $this->schema($this->app(), $this->file));

        $document = $this->written();
        self::assertSame(['counter'], array_keys($document->types));
        self::assertSame(['add', 'rename'], array_keys($document->commands));
        self::assertSame([200, 100, 30], [$document->limits->page, $document->limits->commands, $document->limits->retentionDays]);
        self::assertEquals(JsonSchema::of(['type' => 'object', 'properties' => [
            'id' => ['type' => 'string'], 'title' => ['type' => 'string'], 'slowly' => ['type' => 'integer', 'description' => 'milliseconds to think in the middle of the work'],
        ], 'required' => ['id', 'title'], 'additionalProperties' => false]), ($document->commands['add'] ?? null)?->arguments->schema);

        self::assertSame([0, ["{$this->file} is as the code is."], []], $this->schema($this->app(), $this->file));
        self::assertSame([0, ["{$this->file} is as the code is."], []], $this->schema($this->app(), $this->file, '--check'));
    }

    /** @throws InvalidDocument */
    public function testAnApplicationWithNothingForTheFrontYetHasAnEmptyOne(): void
    {
        $empty = new App(new DatabaseModule(), new SyncModule(), new SharedModule());

        self::assertSame([0, ["{$this->file} is written."], []], $this->schema($empty, $this->file));

        $document = $this->written();
        self::assertSame([[], [], []], [$document->types, $document->reads, $document->commands]);
        self::assertSame([0, ["{$this->file} is as the code is."], []], $this->schema($empty, $this->file, '--check'));
        self::assertSame([0, ["{$this->file} is written."], []], $this->schema($this->app(), $this->file), 'what is new breaks nobody');
    }

    public function testItIsWrittenIntoTheUsualFile(): void
    {
        $before = (string) getcwd();
        chdir($this->directory);

        try {
            self::assertSame([0, ['sync.schema.json is written.'], []], $this->schema($this->app()));
        } finally {
            chdir($before);
        }

        self::assertFileExists("{$this->directory}/sync.schema.json");
    }

    public function testTheCheckWritesNothing(): void
    {
        $behind = "{$this->file} is behind the code: call sync:schema and commit it.";

        self::assertSame([1, [], [$behind]], $this->schema($this->app(), $this->file, '--check'));
        self::assertFileDoesNotExist($this->file);

        $this->schema($this->app(), $this->file, '--days=31');
        $before = file_get_contents($this->file);
        $broken = '/limits/retentionDays: It was 31 and is 30.';
        self::assertSame([1, [], [$broken, $behind]], $this->schema($this->app(), $this->file, '--check'));
        self::assertSame([1, [], [$broken, $behind]], $this->schema($this->app(), $this->file, '--check', '--accept'));
        self::assertStringEqualsFile($this->file, (string) $before);
    }

    /** @throws InvalidDocument */
    public function testWhatBreaksAFrontIsWrittenOnPurposeOnly(): void
    {
        $this->schema($this->app(), $this->file, '--days=31');

        self::assertSame([1, [], ['/limits/retentionDays: It was 31 and is 30.', self::BREAKS]], $this->schema($this->app(), $this->file));
        self::assertSame(31, $this->written()->limits->retentionDays);
        self::assertSame([0, ["{$this->file} is written."], ['/limits/retentionDays: It was 31 and is 30.']], $this->schema($this->app(), $this->file, '--accept'));
        self::assertSame(30, $this->written()->limits->retentionDays);
        self::assertSame([0, ["{$this->file} is written."], []], $this->schema($this->app(), $this->file, '--days=32'), 'this breaks nobody');
    }

    public function testEveryBreakIsTold(): void
    {
        $limits = static fn(Definition $module) => $module->bind(Limits::class, static fn(): Limits => new Limits(commands: 101));
        $this->schema($this->app($limits), $this->file, '--days=31');

        self::assertSame(
            ['/limits/commands: It was 101 and is 100.', '/limits/retentionDays: It was 31 and is 1.', self::BREAKS],
            $this->schema($this->app(), $this->file, '--days=1')[2],
        );
        self::assertSame(['--days must be greater than or equal to 1'], $this->schema($this->app(), $this->file, '--days=0')[2]);
    }

    public function testAFileThatIsNoSchemaIsNotWrittenOver(): void
    {
        file_put_contents($this->file, '[]');

        self::assertSame([1, [], ["{$this->file} cannot be read, so nobody knows what the front was told: It must be an object.", self::BREAKS]], $this->schema($this->app(), $this->file));
        self::assertStringEqualsFile($this->file, '[]');
    }

    public function testAFileThatCannotBeWrittenIsTold(): void
    {
        self::assertSame([1, [], ["{$this->directory}/no/schema.json cannot be written."]], $this->schema($this->app(), "{$this->directory}/no/schema.json"));
    }

    /** @throws InvalidDocument */
    public function testTheRulesComeFromWhoKnowsThem(): void
    {
        $this->schema($this->app(static function (Definition $module): void {
            $module->bind(Limits::class, static fn(): Limits => new Limits(maxPage: 7));
            $module->bind(Hydrator::class, OnlyTakes::class);
            $module->bind(Describer::class, TakesAndTells::class);
        }), $this->file);
        self::assertSame(7, $this->written()->limits->page);
        self::assertStringContainsString('"maxLength": 5', (string) file_get_contents($this->file));

        unlink($this->file);
        $this->schema($this->app(static fn(Definition $module) => $module->bind(Hydrator::class, TakesAndTells::class)), $this->file);
        self::assertStringContainsString('"maxLength": 5', (string) file_get_contents($this->file));
    }

    public function testAHydratorThatDoesNotTellItsRulesIsNotGuessed(): void
    {
        self::assertSame(
            [1, [], ['The Hydrator of the application does not tell what it takes: let it implement EugeneErg\Sync\Contracts\Describer, or bind one.']],
            $this->schema($this->app(static fn(Definition $module) => $module->bind(Hydrator::class, OnlyTakes::class)), $this->file),
        );
    }

    public function testWhatCannotBeToldIsAnError(): void
    {
        self::assertSame(
            [1, [], ['EugeneErg\Sync\Limits must have #[Type] and exactly one field with #[Key].']],
            $this->schema($this->app(static fn(Definition $module) => $module->sync(NothingGiven::class)), $this->file),
        );
    }

    public function testThereIsNoSuchCommandWithoutSync(): void
    {
        self::assertSame(2, $this->schema(new App(new SharedModule()), $this->file)[0]);
    }

    /** @param null|Closure(Definition): mixed $more */
    private function app(?Closure $more = null): App
    {
        return new App(new SharedModule(static function (Definition $module) use ($more): void {
            $module->sync(Counters::class);
            $more === null ? null : $more($module);
        }));
    }

    /** @return array{int, list<string>, list<string>} */
    private function schema(App $app, string ...$words): array
    {
        $output = new MemoryOutput();
        $code = $app->console(new Environment([]), $output)->run(['console', 'sync:schema', ...array_values($words)]);

        return [$code, $output->lines(), $output->errors()];
    }

    /** @throws InvalidDocument */
    private function written(): Document
    {
        return Reader::read((string) file_get_contents($this->file));
    }
}

final readonly class OnlyTakes implements Hydrator
{
    /** @throws LogicException */
    #[Override]
    public function hydrate(string $class, array $data): never
    {
        throw new LogicException('Nothing is taken here.');
    }
}

final readonly class TakesAndTells implements Describer, Hydrator
{
    /** @throws LogicException */
    #[Override]
    public function hydrate(string $class, array $data): never
    {
        throw new LogicException('Nothing is taken here.');
    }

    #[Override]
    public function describe(string $class): JsonSchema
    {
        return JsonSchema::of(['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'title' => ['type' => 'string', 'maxLength' => 5]]]);
    }
}

final class NothingGiven
{
    /** @throws LogicException */
    #[Read('nothing', Limits::class)]
    public function nothing(): ?Limits
    {
        throw new LogicException('It is never asked.');
    }
}
