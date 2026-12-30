<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use DateTimeImmutable;
use EugeneErg\Auths\Otp\CodeSenderInterface;
use EugeneErg\Auths\ValueObjects\Action;
use EugeneErg\Auths\ValueObjects\ChannelAddress;
use Override;
use RuntimeException;
use SensitiveParameter;

/**
 * By mail() of PHP.
 *
 * @internal
 */
final readonly class CodesByMail implements CodeSenderInterface
{
    public function __construct(private ?string $from) {}

    /** @throws RuntimeException */
    #[Override]
    public function send(ChannelAddress $to, #[SensitiveParameter] string $code, Action $action, DateTimeImmutable $expiresAt): void
    {
        if (!mail($to->value, 'Your code', "{$code} signs you in. If it was not you, ignore this letter.", $this->from === null ? [] : ['From' => $this->from])) {
            throw new RuntimeException('The letter with a code was not taken.');
        }
    }
}
