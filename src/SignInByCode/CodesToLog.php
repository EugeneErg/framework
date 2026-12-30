<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use DateTimeImmutable;
use EugeneErg\Auths\Otp\CodeSenderInterface;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use Override;
use Psr\Log\LoggerInterface;
use SensitiveParameter;

/** @internal */
final readonly class CodesToLog implements CodeSenderInterface
{
    public function __construct(private LoggerInterface $log) {}

    #[Override]
    public function send(ChannelAddress $to, #[SensitiveParameter] string $code, Action $action, DateTimeImmutable $expiresAt): void
    {
        $this->log->info("The code for {$to->value} is {$code}.");
    }
}
