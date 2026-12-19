<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateExpectations extends BaseMigration
{
    public function change(): void
    {
        $this->table('expectations')
            ->addColumn('title', 'string')
            ->addColumn('supplier_id', 'integer', ['null' => true])
            ->addColumn('identity_key', 'string')
            ->addColumn('period', 'integer')
            ->addColumn('start_month', 'string')
            ->addColumn('end_month', 'string', ['null' => true])
            ->addColumn('day', 'integer')
            ->addColumn('estimate', 'decimal', ['precision' => 12, 'scale' => 2])
            ->addColumn('rejected', 'boolean', ['default' => false])
            ->addIndex(['identity_key'], ['unique' => true])
            ->create();

        $this->table('expectation_entries')
            ->addColumn('expectation_id', 'integer')
            ->addColumn('month', 'string')
            ->addColumn('expense_id', 'integer', ['null' => true])
            ->addForeignKey('expectation_id', 'expectations', 'id', ['delete' => 'CASCADE'])
            ->addForeignKey('expense_id', 'expenses', 'id', ['delete' => 'CASCADE'])
            ->addIndex(['expectation_id', 'month'], ['unique' => true])
            ->addIndex(['expense_id'], ['unique' => true])
            ->create();
    }
}
