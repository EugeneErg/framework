<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use EugeneErg\Assert\Attributes as A;

/**
 * Where the files are.
 *
 * @internal
 */
final readonly class UploadSettings
{
    /** @param string $folder that the web server does not give out: strangers have sent what is inside */
    public function __construct(#[A\From('UPLOADS_FOLDER'), A\Regex('~^(/|[A-Za-z]:)~')] public string $folder) {}
}
