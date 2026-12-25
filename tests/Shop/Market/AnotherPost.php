<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Jobs\Attributes\Job;

final readonly class AnotherPost
{
    #[Job('letter')]
    public function count(CountLetters $letters): void {}
}
