<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\SignIn;

use Closure;
use DateTimeImmutable;
use EugeneErg\Auths\Otp\ChallengeId;
use EugeneErg\Framework\SignIn\DatabaseAttempts;
use EugeneErg\Framework\SignIn\DatabaseChallenges;
use EugeneErg\Framework\Tests\Sync\Server;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

/**
 * What several processes do at the same moment, and what is not done in a transaction.
 *
 * @internal
 */
abstract class AtOnceCase extends StorageCase
{
    /** @return iterable<string, array{string, int}> */
    final public static function limits(): iterable
    {
        yield 'codes for one address' => ['send', 3];

        yield 'guesses of one code' => ['guess', 3];

        yield 'a right code' => ['consume', 1];

        yield 'passwords for one login' => ['password', 3];

        yield 'an address for two users' => ['claim', 1];

        yield 'one return from a provider' => ['take', 1];

        yield 'an approval' => ['approve', 1];

        yield 'one finish in the browser' => ['remove', 1];
    }

    /** @throws RuntimeException */
    #[DataProvider('limits')]
    final public function testALimitIsNotPassedTogether(string $what, int $expected): void
    {
        (new Repositories($this->database))->prepare();
        $servers = [];

        for ($number = 0; $number < 8; ++$number) {
            $servers[] = new Server($this->driver(), __DIR__ . '/worker.php');
        }

        foreach ($servers as $number => $server) {
            $server->ask($what, [$number]);
        }

        $answers = array_map(static fn(Server $server): mixed => $server->answer()[0] ?? null, $servers);

        self::assertCount($expected, array_keys($answers, true, true));
        self::assertCount(8 - $expected, array_keys($answers, false, true));
    }

    final public function testAGuessIsNotCountedInATransaction(): void
    {
        $challenges = new DatabaseChallenges($this->database->connection, $this->tables, $this->limits);
        $attempts = new DatabaseAttempts($this->database->connection, $this->tables, $this->limits);
        $now = new DateTimeImmutable('2026-01-01');

        /** @var list<Closure(): mixed> $guesses */
        $guesses = [static fn(): mixed => $challenges->attempt(new ChallengeId('a'), 5, $now), static fn(): bool => $attempts->add('a', 5, $now, $now)];

        foreach ($guesses as $guess) {
            try {
                $this->database->connection->transaction($guess);
                self::fail('It is counted, and may be forgotten.');
            } catch (LogicException $exception) {
                self::assertStringContainsString('outside of a transaction', $exception->getMessage());
            }
        }
    }
}
