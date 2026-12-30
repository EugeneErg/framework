<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Modules;

use EugeneErg\AssertContainer\Container;
use EugeneErg\AssertContainer\Instance;
use EugeneErg\AssertContainer\Problem;
use EugeneErg\Framework\Http\SyncSettings;
use EugeneErg\Framework\HealthCheck;
use EugeneErg\Framework\Module;
use EugeneErg\Framework\SystemClock;
use EugeneErg\Jobs\Contracts\Serializer;
use EugeneErg\Jobs\Contracts\Store;
use EugeneErg\Jobs\JobMethods;
use EugeneErg\Jobs\SimpleSerializer;
use EugeneErg\Migrations\Migration;
use EugeneErg\Migrations\Migrator;
use EugeneErg\PreparerPdo\Connection;
use Psr\Container\ContainerExceptionInterface;
use EugeneErg\Framework\ErrorLog;
use EugeneErg\Framework\NumberedLog;
use EugeneErg\Framework\RequestNumber;
use EugeneErg\Framework\Signals\Channels;
use EugeneErg\Sync\Contracts\Journal;
use EugeneErg\Sync\Contracts\SignalSender;
use EugeneErg\Sync\Signals;
use EugeneErg\Sync\Topics;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;

/**
 * All the modules together: whose a class is, what is given to the container, and what does not agree between them.
 * It loads no class, so an application pays little for it at every start.
 *
 * @internal
 */
final readonly class ModuleMap
{
    /** @var array<string, DefinedModule> by the keys of the names */
    private array $modules;

    /** @var array<string, DefinedModule> who has told how to make a service, by the key of the service */
    private array $makers;

    /** @var array<class-string, array<array-key, mixed>|object|string> */
    public array $given;

    /** @var array<string, class-string> by the keys of the names */
    public array $settings;

    /** Whether there is where to keep them: their commands are there before the first module has something to do. */
    public bool $hasSync;
    public bool $hasJobs;

    /** @var list<class-string> what is given to sync */
    public array $syncs;

    /** @var list<class-string> what does the jobs */
    public array $jobs;

    /** @var array<string, class-string<SignalSender>> by what the signals go, by the keys of the names */
    public array $channels;

    /** @var array<string, class-string<HealthCheck>> by the keys of the names */
    public array $checks;

    /** @var array<string, class-string> of the console, by the keys of the names */
    public array $commands;

    /** @var array<string, class-string<Migration>> by the keys of the names, in the order they are to be done */
    public array $migrations;

    /** @var list<Problem> */
    public array $problems;

    /** @param array<Module> $modules */
    public function __construct(array $modules)
    {
        $defined = $makers = $given = $settings = $problems = $namespaces = $syncs = $jobs = $channels = $checks = $commands = [];

        foreach ($modules as $module) {
            $definition = DefinedModule::of($module);
            $key = ClassKey::of($definition->class);
            $namespace = $definition->namespace();

            if (isset($defined[$key])) {
                $problems[] = new Problem($definition->class, 'It is in the application twice.');

                continue;
            }

            if ($namespace !== '' && isset($namespaces[$namespace])) {
                $problems[] = new Problem($definition->class, "It is in one namespace with {$namespaces[$namespace]}: a module owns the classes of its namespace, so give each its own.");
            }

            $defined[$key] = $definition;
            $namespaces[$namespace] = $definition->class;
            $told = $definition->bindings();
            $syncs += $definition->syncs();
            $jobs += $definition->works();
            $channels += $definition->channels();
            $checks += $definition->checks();
            $commands += $definition->commandClasses();

            foreach ($definition->settingsClasses() as $class) {
                $settings[ClassKey::of($class)] = $class;
                $told[] = [$class, []];
            }

            foreach ($told as [$class, $service]) {
                $maker = $makers[ClassKey::of($class)] ?? null;

                if ($maker !== null) {
                    $problems[] = new Problem(ltrim($class, '\\'), $maker === $definition
                        ? "{$definition->class} tells twice how to make it."
                        : "Both {$maker->class} and {$definition->class} tell how to make it: leave it to one of them.");

                    continue;
                }

                $makers[ClassKey::of($class)] = $definition;
                $given[$class] = $service;
            }
        }

        $offered = [];

        foreach ($defined as $definition) {
            foreach ($definition->offers() as $key => [$class, $service, $needed]) {
                $other = $offered[$key] ?? null;

                if ($other !== null) {
                    $problems[] = new Problem(ltrim($class, '\\'), "Both {$other->class} and {$definition->class} offer it: say by bind() how to make it.");
                } elseif (!isset($makers[$key])) {
                    $offered[$key] = $makers[$key] = $definition;
                    $given[$class] = $service;

                    foreach ($needed as $one) {
                        $settings[ClassKey::of($one)] = $one;
                        $makers[ClassKey::of($one)] = $definition;
                        $given[$one] = [];
                    }
                }
            }
        }

        if (isset($makers[ClassKey::of(SignalSender::class)])) {
            $channels[ClassKey::of(SignalSender::class)] = SignalSender::class; // one may be bound without a word about signals
        }

        if ($syncs !== [] || $channels !== []) {
            if (!isset($makers[ClassKey::of(SyncSettings::class)])) {
                $settings[ClassKey::of(SyncSettings::class)] = SyncSettings::class;
                $given[SyncSettings::class] = [];
            }

            if (!isset($makers[ClassKey::of(Signals::class)])) {
                $given[Channels::class] = ['all' => array_map(static fn(string $class): Instance => new Instance($class), $channels)];
                $given[Signals::class] = static fn(Channels $channels, SyncSettings $settings, LoggerInterface $log): Signals => $channels->signals(new Topics($settings->secret->reveal()), $log);
            }
        }

        $jobs = array_values($jobs);

        $this->hasSync = $syncs !== [] || isset($given[Journal::class]);
        $this->hasJobs = $jobs !== [] || isset($given[Store::class]);

        if ($this->hasJobs) {
            $given[JobMethods::class] = static fn(): JobMethods => JobMethods::of($jobs);

            if (!isset($makers[ClassKey::of(Serializer::class)])) {
                $given[Serializer::class] = SimpleSerializer::class;
            }
        }

        if (!isset($makers[ClassKey::of(ClockInterface::class)])) {
            $given[ClockInterface::class] = SystemClock::class;
        }

        if (!isset($makers[ClassKey::of(LoggerInterface::class)])) {
            $given[LoggerInterface::class] = static fn(RequestNumber $number): LoggerInterface => new NumberedLog(new ErrorLog(), $number);
        }

        $given[HealthChecks::class] = new HealthChecks($this); // the application gives another, with the services
        $this->modules = $defined;
        $this->makers = $makers;
        $this->given = $given;
        $this->settings = $settings;
        $this->syncs = array_values($syncs);
        $this->jobs = $jobs;
        $this->channels = $channels;
        $this->checks = $checks;
        $this->commands = $commands;
        $this->migrations = $this->changes();
        $this->problems = [...$problems, ...$this->absent()];
    }

    /** @throws ContainerExceptionInterface when the services were not checked */
    public function migrator(Container $services): Migrator
    {
        return new Migrator($services->get(Connection::class), $services->get(ClockInterface::class), array_map($services->get(...), $this->migrations));
    }

    /** @return array<string, DefinedModule> */
    public function modules(): array
    {
        return $this->modules;
    }

    public function maker(string $class): ?DefinedModule
    {
        return $this->makers[ClassKey::of($class)] ?? null;
    }

    /**
     * The module of the innermost namespace the class is in; for a class of a library, the module that has told how to
     * make it. A class of a library nobody has told about is of no module, and is free for all.
     */
    public function owner(string $class): ?DefinedModule
    {
        $owner = null;

        foreach ($this->modules as $module) {
            if ($module->holds($class) && ($owner === null || $owner->holds($module->class))) {
                $owner = $module;
            }
        }

        return $owner ?? $this->maker($class);
    }

    /**
     * Those of a module go after those of the modules it uses: its tables may refer to theirs.
     *
     * @return array<string, class-string<Migration>>
     */
    private function changes(): array
    {
        $changes = $done = [];
        $follow = function (string $key) use (&$follow, &$changes, &$done): void {
            $module = $this->modules[$key] ?? null;

            if ($module === null || isset($done[$key])) {
                return;
            }

            $done[$key] = $key;
            array_map($follow, array_keys($module->used()));
            $changes += $module->changes();
        };
        array_map($follow, array_keys($this->modules));

        return $changes;
    }

    /** @return list<Problem> */
    private function absent(): array
    {
        $problems = [];

        foreach ($this->modules as $module) {
            foreach ($module->used() as $key => $used) {
                if (!isset($this->modules[$key])) {
                    $problems[] = new Problem($module->class, "It uses {$used}, which is not in the application: add it to new App(...).");
                }
            }
        }

        return $problems;
    }
}
