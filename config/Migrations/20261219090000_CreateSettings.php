<?php
declare(strict_types=1);

use Migrations\BaseMigration;

class CreateSettings extends BaseMigration
{
    public function up(): void
    {
        $table = $this->table('settings');
        $table->addColumn('setting_key', 'string', [
            'limit' => 100,
            'null' => false,
        ]);
        $table->addColumn('setting_value', 'text', [
            'null' => true,
            'default' => null,
        ]);
        $table->addColumn('created', 'datetime', [
            'default' => null,
            'null' => false,
        ]);
        $table->addColumn('modified', 'datetime', [
            'default' => null,
            'null' => false,
        ]);
        $table->addIndex(['setting_key'], [
            'unique' => true,
            'name' => 'settings_key_unique',
        ]);
        $table->create();
    }

    public function down(): void
    {
        $this->table('settings')->drop()->save();
    }
}
