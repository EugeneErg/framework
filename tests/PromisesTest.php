<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use SplFileInfo;

/**
 * A class is promised to those who use the framework only on purpose: a new one is either here or @internal.
 *
 * @internal
 */
#[CoversNothing]
final class PromisesTest extends TestCase
{
    private const array PROMISED = [
        'App',
        'Commands',
        'Cors\CorsModule',
        'Database\DatabaseModule',
        'Definition',
        'ErrorLog',
        'HealthCheck',
        'Health\HealthModule',
        'Http\InvalidRequest',
        'Http\ProblemWriter',
        'Http\Requests',
        'Http\StandardProblems',
        'Http\WebModule',
        'Jobs\JobsModule',
        'Jobs\Waiting',
        'Module',
        'NumberedLog',
        'Report',
        'RequestNumber',
        'SignInByCode\Addresses',
        'SignInByCode\Emails',
        'SignInByCode\SignInByCodeModule',
        'SignInByCode\Users',
        'SignIn\Having',
        'SignIn\SignInModule',
        'SignIn\SignedIn',
        'SignIn\SignedInByCookie',
        'Sync\SyncModule',
        'SystemClock',
        'Uploads\UploadsModule',
        'WrongApplication',
    ];

    public function testOnlyTheseClassesArePromised(): void
    {
        $promised = [];
        $folder = \dirname(__DIR__) . '/src/';

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = strtr(substr($file->getPathname(), \strlen($folder), -4), '/', '\\');

            /** @var class-string $class */
            $class = "EugeneErg\\Framework\\{$name}";

            if (!str_contains((string) (new ReflectionClass($class))->getDocComment(), '@internal')) {
                $promised[] = $name;
            }
        }

        sort($promised);
        self::assertSame(self::PROMISED, $promised);
    }

    public function testTheyGiveAndTakeOnlyWhatIsPromised(): void
    {
        $wrong = [];

        foreach (self::PROMISED as $name) {
            /** @var class-string $class */
            $class = "EugeneErg\\Framework\\{$name}";
            $of = new ReflectionClass($class);
            $types = array_map(static fn(ReflectionProperty $property): ?ReflectionType => $property->getType(), $of->getProperties(ReflectionProperty::IS_PUBLIC));

            foreach ($of->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (!str_contains((string) $method->getDocComment(), '@internal')) {
                    $types = [...$types, $method->getReturnType(), ...array_map(static fn(ReflectionParameter $parameter): ?ReflectionType => $parameter->getType(), $method->getParameters())];
                }
            }

            foreach ($types as $type) {
                foreach ($type instanceof ReflectionUnionType ? $type->getTypes() : [$type] as $one) {
                    $told = $one instanceof ReflectionNamedType ? $one->getName() : '';

                    if ((class_exists($told) || interface_exists($told)) && str_contains((string) (new ReflectionClass($told))->getDocComment(), '@internal')) {
                        $wrong[] = "{$name}: {$told}";
                    }
                }
            }
        }

        self::assertSame([], $wrong);
    }
}
