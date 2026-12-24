<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Attributes\Command;
use EugeneErg\AssertConsole\Output;
use EugeneErg\Sync\Contracts\Describer;
use EugeneErg\Sync\Contracts\Hydrator;
use EugeneErg\Sync\Limits;
use EugeneErg\Sync\Schema\Compiler;
use EugeneErg\Sync\Schema\Documentation;
use EugeneErg\Sync\Schema\InvalidSchema;
use EugeneErg\Sync\SimpleHydrator;
use EugeneErg\SyncSchema\Compatibility;
use EugeneErg\SyncSchema\Document;
use EugeneErg\SyncSchema\InvalidDocument;
use EugeneErg\SyncSchema\Reader;
use EugeneErg\SyncSchema\Writer;
use JsonException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;
use ReflectionException;

/** @internal */
#[Command('sync:schema', 'Writes what the server has for the front, and tells what would break a front that is out there')]
final readonly class WriteSchema
{
    /** @param list<class-string> $syncs */
    public function __construct(private ContainerInterface $services, private array $syncs) {}

    /**
     * @throws ContainerExceptionInterface when Describer, Hydrator or Limits cannot be made
     * @throws JsonException
     * @throws ReflectionException
     */
    public function __invoke(SchemaArguments $arguments, Output $output): int
    {
        $describer = $this->describer();

        if ($describer === null) {
            $output->error('The Hydrator of the application does not tell what it takes: let it implement ' . Describer::class . ', or bind one.');

            return Entry::FAILED;
        }

        try {
            $document = Documentation::of(Compiler::compile($this->syncs), $describer, $this->limits(), $arguments->days);
        } catch (InvalidSchema $exception) {
            $output->error($exception->getMessage());

            return Entry::FAILED;
        }

        $written = is_file($arguments->file) ? file_get_contents($arguments->file) : false;
        $now = Writer::write($document);

        if ($written === $now) {
            $output->line("{$arguments->file} is as the code is.");

            return 0;
        }

        $breaks = $written === false ? [] : self::breaks($written, $document, $arguments->file);
        array_map($output->error(...), $breaks);

        if ($arguments->check) {
            $output->error("{$arguments->file} is behind the code: call sync:schema and commit it.");

            return Entry::FAILED;
        }

        if ($breaks !== [] && !$arguments->accept) {
            $output->error('This breaks a front that is out there, so nothing is written. If it is on purpose, say --accept.');

            return Entry::FAILED;
        }

        if (@file_put_contents($arguments->file, $now) === false) {
            $output->error("{$arguments->file} cannot be written.");

            return Entry::FAILED;
        }

        $output->line("{$arguments->file} is written.");

        return 0;
    }

    /** @return list<string> */
    private static function breaks(string $written, Document $document, string $file): array
    {
        try {
            $breaks = Compatibility::breaks(Reader::read($written), $document);
        } catch (InvalidDocument $exception) {
            return ["{$file} cannot be read, so nobody knows what the front was told: {$exception->getMessage()}"];
        }

        $texts = [];

        foreach ($breaks as $break) {
            $texts[] = $break->text();
        }

        return $texts;
    }

    /**
     * Who knows the rules of the arguments: the one that is bound, or the hydrator itself.
     *
     * @throws ContainerExceptionInterface
     */
    private function describer(): ?Describer
    {
        $told = null;

        foreach ([Describer::class, Hydrator::class] as $class) {
            $told ??= $this->services->has($class) ? $this->services->get($class) : null;
        }

        return $told === null ? new SimpleHydrator() : ($told instanceof Describer ? $told : null);
    }

    /** @throws ContainerExceptionInterface */
    private function limits(): Limits
    {
        $limits = $this->services->has(Limits::class) ? $this->services->get(Limits::class) : null;

        return $limits instanceof Limits ? $limits : new Limits();
    }
}
