<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use RuntimeException;

/** A server process of its own, as in PHP-FPM. */
final class Server
{
    /** @var resource */
    private $process;

    /** @var array<int, resource> */
    private array $pipes = [];

    /** @throws RuntimeException */
    public function __construct()
    {
        $environment = ['DATABASE' => (string) getenv('DATABASE'), 'DATABASE_USER' => (string) getenv('DATABASE_USER'), 'DATABASE_PASSWORD' => (string) getenv('DATABASE_PASSWORD')];
        $process = proc_open([PHP_BINARY, __DIR__ . '/worker.php'], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes, null, $environment + getenv());
        $this->process = \is_resource($process) ? $process : throw new RuntimeException('The process has not started.');
        $this->pipes = $pipes;

        if ($this->line() !== 'ready') {
            throw new RuntimeException('The process is not ready.');
        }
    }

    public function __destruct()
    {
        $this->kill();
    }

    /**
     * @param array<string, mixed> $request
     *
     * @throws RuntimeException
     */
    public function ask(string $path, array $request): void
    {
        fwrite($this->pipe(0), $path . ' ' . json_encode($request) . "\n");
    }

    /**
     * @return array<mixed>
     *
     * @throws RuntimeException
     */
    public function answer(): array
    {
        $answer = json_decode($this->line(), true);

        return \is_array($answer) ? $answer : [];
    }

    /** Dies at once, as from a lack of memory. */
    public function kill(): void
    {
        if (\is_resource($this->process)) {
            proc_terminate($this->process, 9);
            proc_close($this->process);
        }
    }

    /** @throws RuntimeException */
    private function line(): string
    {
        return trim((string) fgets($this->pipe(1)));
    }

    /**
     * @return resource
     *
     * @throws RuntimeException
     */
    private function pipe(int $number)
    {
        return $this->pipes[$number] ?? throw new RuntimeException('There is no such pipe.');
    }
}
