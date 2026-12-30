<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Uploads;

use EugeneErg\Preparer\Ddl\CreateIndex;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Ddl\DdlStatement;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;

/**
 * What files there are. The files themselves are not here.
 *
 * @internal
 */
final readonly class UploadTable
{
    /**
     * "place" is a hash of the owner and the name: an owner has one file with a name, to the letter, whatever the database
     * thinks of letters. "expires_at" is null while the file is kept.
     */
    public Table $uploads;

    public function __construct(?string $schema = null)
    {
        $this->uploads = new Table('uploads', $schema, [
            'id' => Column::varchar(32)->primaryKey(),
            'owner' => Column::varchar(255),
            'name' => Column::varchar(100),
            'place' => Column::varchar(64),
            'length' => Column::bigInt(),
            'received' => Column::bigInt(),
            'metadata' => Column::text(),
            'expires_at' => Column::timestampTz()->nullable(),
        ]);
    }

    /** @return list<DdlStatement> what creates the table in an empty database */
    public function create(): array
    {
        return [
            new CreateTable($this->uploads),
            new CreateIndex('uploads_place', $this->uploads, [$this->uploads->place], unique: true),
            new CreateIndex('uploads_owner', $this->uploads, [$this->uploads->owner]),
            new CreateIndex('uploads_expires_at', $this->uploads, [$this->uploads->expires_at]),
        ];
    }
}
