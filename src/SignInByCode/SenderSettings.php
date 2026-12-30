<?php

declare(strict_types=1);

namespace EugeneErg\Framework\SignInByCode;

use EugeneErg\Assert\Attributes as A;

/**
 * How the codes are sent until the application says it by a CodeSenderInterface of its own.
 *
 * @internal
 */
final readonly class SenderSettings
{
    public function __construct(
        #[A\From('CODES_BY')]
        public CodesBy $by,
        #[A\From('MAIL_FROM'), A\Email]
        public ?string $from = null,
    ) {}
}
