<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Shared;

use EugeneErg\Migrations\Migration;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;
use Override;

final readonly class CreateUsers implements Migration
{
    #[Override]
    public function name(): string
    {
        return 'shared:users';
    }

    #[Override]
    public function steps(): array
    {
        return [new CreateTable(new Table('users', columns: ['id' => Column::bigInt()->primaryKey()]))];
    }
}
