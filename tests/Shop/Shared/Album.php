<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Shared;

use EugeneErg\Sync\Attributes\Command;
use EugeneErg\Sync\Commands\Context;
use EugeneErg\Sync\Commands\Rejected;
use EugeneErg\Uploads\SmallerCopies;
use EugeneErg\Uploads\Uploads;

/** A class of the application that keeps files. */
final readonly class Album
{
    public function __construct(public Uploads $uploads, public SmallerCopies $copies) {}

    /** @throws Rejected */
    #[Command('addPhoto', rejects: ['not_a_photo' => 'It is something else.'])]
    public function add(AddPhoto $new, Context $context): string
    {
        $this->uploads->keep($new->photo);
        $context->nothingChanged();

        return $this->uploads->type($new->photo) === $new->type ? $new->photo : throw new Rejected('not_a_photo', 'It is something else.');
    }
}
