<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Unchecked split checkboxes were saved as person 0, which took a share of the expense.
 */
class RemoveInvalidExpenseSplits extends BaseMigration
{
    public function up(): void
    {
        // Equalise the remaining shares first, while person 0 still marks the affected expenses.
        $this->execute(<<<'SQL'
UPDATE expense_splits
SET share_ratio = 1.0 / (
    SELECT COUNT(*) FROM expense_splits valid
    WHERE valid.expense_id = expense_splits.expense_id AND valid.person_id <> 0
)
WHERE person_id <> 0
    AND expense_id IN (SELECT expense_id FROM expense_splits WHERE person_id = 0)
SQL);
        $this->execute('DELETE FROM expense_splits WHERE person_id = 0');
    }

    public function down(): void
    {
        // The invalid rows are not restored.
    }
}
