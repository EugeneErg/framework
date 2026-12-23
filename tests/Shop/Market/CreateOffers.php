<?php

declare(strict_types=1);

namespace EugeneErg\Framework\Tests\Shop\Market;

use EugeneErg\Migrations\Migration;
use EugeneErg\Preparer\Ddl\CreateTable;
use EugeneErg\Preparer\Schema\Column;
use EugeneErg\Preparer\Source\Table;
use Override;

final readonly class CreateOffers implements Migration
{
    #[Override]
    public function name(): string
    {
        return 'market:offers';
    }

    #[Override]
    public function steps(): array
    {
        return [new CreateTable(new Table('offers', columns: ['id' => Column::bigInt()->primaryKey()]))];
    }
}
