<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Sync;

use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What several processes do at the same moment.
 *
 * @internal
 */
abstract class AtOnceCase extends TestCase
{
    private const string PHONE = 'phone_________________________';
    private const string LAPTOP = 'laptop________________________';

    private Database $database;

    #[Override]
    protected function setUp(): void
    {
        $this->database = new Database($this->driver());
        $this->database->reset();
    }

    abstract protected function driver(): Driver;

    /** @throws RuntimeException */
    final public function testTheSameCommandIsDoneOnce(): void
    {
        $servers = $this->servers(4);

        foreach ($servers as $server) {
            $server->ask('commands', self::command(self::PHONE, 1, 'add', 'one', 200));
        }

        $answers = array_map(static fn(Server $server): array => $server->answer(), $servers);

        self::assertSame('done', self::outcome($answers[0] ?? [])['status'] ?? null);
        self::assertCount(1, array_unique(array_map(json_encode(...), $answers)));
        self::assertSame([1, ['one']], $this->state());
    }

    /** @throws RuntimeException */
    final public function testOneOfTwoWinsAndTheOtherLearnsOfIt(): void
    {
        foreach ([[self::PHONE, self::LAPTOP], [self::LAPTOP, self::PHONE]] as $clients) {
            $this->database->reset();
            $servers = $this->servers(2);

            foreach ($servers as $number => $server) {
                $server->ask('commands', self::command($clients[$number] ?? '', 1, 'rename', "by {$number}", 200, 0));
            }

            $outcomes = array_map(static fn(Server $server): array => self::outcome($server->answer()), $servers);
            $statuses = array_column($outcomes, 'status');
            sort($statuses);
            self::assertSame(['done', 'rejected'], $statuses);
            self::assertContains('conflict', array_column(array_column($outcomes, 'error'), 'code'));
            self::assertSame(1, $this->state()[0]);
            self::assertCount(1, $this->state()[1]);
        }
    }

    /** @throws RuntimeException */
    final public function testManyClientsAddToOneCounter(): void
    {
        $servers = $this->servers(4);
        $waiting = [1, 1, 1, 1];
        $failed = 0;

        while ($waiting !== []) {
            foreach ($waiting as $number => $seq) {
                ($servers[$number] ?? new Server($this->driver()))->ask('commands', self::command(self::PHONE . $number, $seq, 'add', "{$number}-{$seq}", 1));
            }

            foreach ($waiting as $number => $seq) {
                $answer = ($servers[$number] ?? new Server($this->driver()))->answer();

                if (($answer['failed'] ?? []) !== []) {
                    ++$failed; // a client sends it again

                    continue;
                }

                self::assertSame('done', self::outcome($answer)['status'] ?? null);

                if ($seq === 25) {
                    unset($waiting[$number]);
                } else {
                    ++$waiting[$number];
                }
            }
        }

        [$revision, $lines] = $this->state();
        self::assertSame(100, $revision);
        self::assertCount(100, array_unique(array_filter($lines, is_string(...))));
        self::assertCount(100, $lines);
        self::assertLessThan(100, $failed);
    }

    /** @throws RuntimeException */
    final public function testADeadProcessLeavesNothing(): void
    {
        $server = new Server($this->driver());
        $command = self::command(self::PHONE, 1, 'add', 'one', 60_000);
        $server->ask('commands', $command);

        while (!$this->database->isBusy()) {
            usleep(150_000); // MySQL tells it anew only when it was not asked for a tenth of a second
        }

        $server->kill();
        self::assertSame([0, []], $this->state());

        $next = new Server($this->driver());
        $next->ask('commands', self::command(self::PHONE, 1, 'add', 'one'));
        self::assertSame('done', self::outcome($next->answer())['status'] ?? null);
        self::assertSame([1, ['one']], $this->state());
    }

    /** @throws RuntimeException */
    final public function testOutcomesAndDataAreOfOneMoment(): void
    {
        [$writer, $reader] = [new Server($this->driver()), new Server($this->driver())];
        $read = ['client' => self::PHONE, 'since' => 0, 'reads' => ['c' => ['name' => '$record', 'args' => ['type' => 'counter', 'key' => '1'], 'select' => ['title' => true]]]];
        $seen = [];

        for ($seq = 1; $seq <= 40; ++$seq) {
            $writer->ask('commands', self::command(self::PHONE, $seq, 'add', "{$seq}", 2));
            $reader->ask('read', $read);
            $answer = $reader->answer();
            $outcomes = \is_array($answer['outcomes'] ?? null) ? \count($answer['outcomes']) : -1;
            self::assertStringContainsString("\"v\":{\"revision\":{$outcomes},", (string) json_encode($answer), 'the data hold exactly the commands which are told to be done');
            $seen[$seq - $outcomes] = true;
            $writer->answer();
        }

        self::assertNotSame([], $seen);
    }

    /**
     * @return list<Server>
     *
     * @throws RuntimeException
     */
    private function servers(int $count): array
    {
        return array_map(fn(): Server => new Server($this->driver()), range(1, $count));
    }

    /** @return array<string, mixed> */
    private static function command(string $client, int $seq, string $name, string $title, int $slowly = 0, ?int $version = null): array
    {
        $seen = $version === null ? [] : [['t' => 'counter', 'k' => '1', 'version' => $version, 'own' => []]];

        return ['client' => $client, 'commands' => [['seq' => $seq, 'name' => $name, 'args' => ['id' => '1', 'title' => $title, 'slowly' => $slowly], 'seen' => $seen]]];
    }

    /**
     * @param array<mixed> $answer
     *
     * @return array<mixed>
     */
    private static function outcome(array $answer): array
    {
        self::assertSame([], $answer['failed'] ?? null);
        $outcome = \is_array($answer['outcomes'] ?? null) ? $answer['outcomes'][0] ?? null : null;

        return \is_array($outcome) ? $outcome : [];
    }

    /** @return array{mixed, list<mixed>} the revision of the counter and the lines the commands have left */
    private function state(): array
    {
        return [$this->database->values('SELECT revision FROM counters WHERE id = 1')[0] ?? null, $this->database->values('SELECT line FROM notes ORDER BY id')];
    }
}
