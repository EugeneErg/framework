<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Console;

use EugeneErg\AssertConsole\Console;
use EugeneErg\AssertConsole\Output;
use EugeneErg\AssertEnv\Environment;
use EugeneErg\Framework\App;
use EugeneErg\Framework\Jobs\ForgetJobs;
use EugeneErg\Framework\Jobs\RetryJobs;
use EugeneErg\Framework\Jobs\ShowFailed;
use EugeneErg\Framework\Jobs\Work;
use EugeneErg\Framework\Modules\ModuleMap;
use EugeneErg\Framework\WrongApplication;
use Psr\Container\ContainerExceptionInterface;

/**
 * Where a command comes in.
 *
 * @internal
 */
final readonly class Entry
{
    /** The command was not done. */
    public const int FAILED = 1;

    /** @internal by {@see App::console()} */
    public function __construct(private App $app, private ModuleMap $map, private Environment $environment, private Output $output) {}

    /**
     * @param list<string> $words as $argv has them
     *
     * @return int the exit code
     *
     * @throws ContainerExceptionInterface when the services were not checked
     */
    public function run(array $words): int
    {
        $services = new LateServices($this->app, $this->map, $this->environment);
        $isCheck = ($words[1] ?? '') === 'check'; // it has to tell what is wrong with the others
        $console = new Console($services, $isCheck ? [Check::class] : self::commands($this->map), $this->output);
        $problems = $console->problems();

        if ($problems !== []) {
            return $this->refuse($problems);
        }

        try {
            return $console->run($words);
        } catch (WrongApplication $exception) {
            return $this->refuse([$exception->getMessage()]);
        }
    }

    /**
     * @internal
     *
     * @return array<class-string>
     */
    public static function commands(ModuleMap $map): array
    {
        return [Check::class, ...($map->migrations === [] ? [] : [Migrate::class, MigrationStatus::class, AssumeMigrations::class, SettleMigration::class]), ...($map->hasSync ? [WriteSchema::class] : []), ...($map->hasJobs ? [Work::class, ShowFailed::class, RetryJobs::class, ForgetJobs::class] : []), ...$map->commands];
    }

    /** @param list<string> $errors */
    private function refuse(array $errors): int
    {
        array_map($this->output->error(...), $errors);

        return self::FAILED;
    }
}
