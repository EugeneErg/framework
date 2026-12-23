<?php

declare(strict_types=1);

namespace EugeneErg\Framework;

use Override;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

/**
 * The log of PHP itself, where "error_log" of its settings says: the standard output for errors as a rule. An
 * application takes it when none of its modules binds a logger of its own, so that no failure goes unseen.
 */
final class ErrorLog extends AbstractLogger
{
    /**
     * @param mixed        $level
     * @param array<mixed> $context an exception goes by the key "exception", as PSR-3 has it
     */
    #[Override]
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $exception = $context['exception'] ?? null;
        unset($context['exception']);
        $text = '[' . (\is_string($level) ? $level : 'log') . "] {$message}";

        if ($context !== []) {
            $text .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        // a trace is not written: it may hold the arguments, and a password among them
        for (; $exception instanceof Throwable; $exception = $exception->getPrevious()) {
            $text .= PHP_EOL . '  ' . $exception::class . ": {$exception->getMessage()} at {$exception->getFile()}:{$exception->getLine()}";
        }

        error_log($text);
    }
}
