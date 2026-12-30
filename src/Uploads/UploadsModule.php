<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use EugeneErg\Framework\Definition;
use EugeneErg\Framework\Module;
use EugeneErg\Router\ForEveryone;
use EugeneErg\Sync\Contracts\Files;
use EugeneErg\Uploads\Contracts\Bytes;
use EugeneErg\Uploads\Contracts\Owners;
use EugeneErg\Uploads\Contracts\Records;
use EugeneErg\Uploads\Contracts\Shrinker;
use EugeneErg\Uploads\Disk;
use EugeneErg\Uploads\InterventionShrinker;
use EugeneErg\Uploads\Limits;
use EugeneErg\Uploads\SmallerCopies;
use EugeneErg\Uploads\TusHandler;
use EugeneErg\Uploads\Uploads;
use Override;

/**
 * Takes files by pieces at "/files", and keeps in the database what files there are, so that a file is kept in one
 * transaction with the data about it. It takes the Connection some module shares, and the Accounts of sync tell who brings.
 */
final readonly class UploadsModule implements Module
{
    public function __construct(private Limits $limits = new Limits(), private string $path = '/files') {}

    #[Override]
    public function define(Definition $module): void
    {
        $module->offer(Records::class, DatabaseRecords::class);
        $module->offer(Bytes::class, static fn(UploadSettings $settings): Bytes => new Disk($settings->folder), UploadSettings::class);
        $module->offer(Owners::class, AccountOwners::class);
        $module->offer(Files::class, AccountFiles::class);
        $module->offer(Shrinker::class, static fn(): Shrinker => new InterventionShrinker());
        $module->bind(Uploads::class, ['limits' => $this->limits]);
        $module->bind(SmallerCopies::class, []);
        $module->share(Uploads::class, SmallerCopies::class);
        $module->migrations(CreateUploadTable::class);
        $module->health(UploadsHealth::class);
        $module->commands(ForgetUploads::class);

        foreach (['POST', 'OPTIONS'] as $method) {
            $module->route($method, $this->path, TusHandler::class, new ForEveryone()); // it asks Owners by itself
        }

        foreach (['HEAD', 'PATCH', 'DELETE', 'POST', 'OPTIONS'] as $method) { // POST is for those who have no other method
            $module->route($method, "{$this->path}/{id}", TusHandler::class, new ForEveryone());
        }
    }
}
