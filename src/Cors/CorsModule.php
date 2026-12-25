<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Cors;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;

/** For a front on another domain: a browser lets its pages ask the application. Where the front is, the environment tells. */
final readonly class CorsModule implements Module
{
    /** What JSON, a token, sync and the files need. */
    private const array HEADERS = ['Content-Type', 'Authorization', 'Sync-Protocol', 'Tus-Resumable', 'Upload-Length', 'Upload-Metadata', 'Upload-Offset', 'X-HTTP-Method-Override'];

    /** @param list<string> $headers of your own the front sends: ['X-Organization-Id'] */
    public function __construct(private array $headers = []) {}

    #[Override]
    public function define(Definition $module): void
    {
        $headers = [...self::HEADERS, ...$this->headers];

        $module->settings(CorsSettings::class);
        $module->bind(Cors::class, static fn(ResponseFactoryInterface $responses, CorsSettings $settings): Cors => new Cors($responses, $settings, $headers));
    }
}
