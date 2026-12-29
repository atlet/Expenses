<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Table\SettingsTable;

class ExpensesController extends AppController {
    public function index() {
        $filters = [];
        $query = $this->Expenses->find('all')
            ->contain(['PaidBy', 'ExpenseSplits.People', 'ExpenseCategories', 'Suppliers']);
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
            $value = $this->request->getQuery($key);
            if (is_string($value)) {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
                if ($date && $date->format('Y-m-d') === $value) {
                    $filters[$key] = $value;
                    $query->where(["Expenses.expense_date $operator" => $value]);
                }
            }
        }
        foreach (['expense_category_id', 'supplier_id', 'paid_by_id'] as $key) {
            $value = $this->request->getQuery($key);
            if (is_string($value) && ctype_digit($value) && (int)$value > 0) {
                $filters[$key] = $value;
                $query->where(['Expenses.' . $key => (int)$value]);
            }
        }
        foreach (['expense_category_id', 'supplier_id'] as $key) {
            if ($this->request->getQuery($key) === 'none') {
                $filters[$key] = 'none';
                $query->where(['Expenses.' . $key . ' IS' => null]);
            }
        }
        $status = $this->request->getQuery('status');
        if (in_array($status, ['paid', 'unpaid'], true)) {
            $filters['status'] = $status;
            $query->where(['Expenses.is_paid' => $status === 'paid']);
        }
        $totalQuery = clone $query;
        $totalRow = $totalQuery->contain([], true)->select([
            'total' => $totalQuery->func()->sum('Expenses.amount + Expenses.commission'),
        ])->enableHydration(false)->first();
        $filteredTotal = $totalRow['total'] ?? 0;
        $query->orderBy(['Expenses.expense_date' => 'DESC', 'Expenses.id' => 'DESC']);
        $expenses = $this->paginate($query, ['limit' => 25, 'maxLimit' => 100]);
        $categories = $this->Expenses->ExpenseCategories->find('list')->orderBy(['name' => 'ASC'])->all();
        $suppliers = $this->Expenses->Suppliers->find('list')->orderBy(['name' => 'ASC'])->all();
        $people = $this->Expenses->PaidBy->find('list')->orderBy(['name' => 'ASC'])->all();
        $this->set(compact('expenses', 'filters', 'categories', 'suppliers', 'people', 'filteredTotal'));
    }

    public function view($id = null) {
        $expense = $this->Expenses->get($id, contain: [
            'PaidBy',
            'ExpenseSplits.People',
            'ExpenseCategories',
            'Suppliers',
            'ExpenseAttachments.Uploader'
        ]);

        $this->set(compact('expense'));
    }

    public function add() {
        $expense = $this->Expenses->newEmptyEntity();
        $people = $this->Expenses->PaidBy->find('list')->toArray();
        $availablePersonIds = array_map('intval', array_keys($people));

        $defaults = $this->fetchTable('Settings')->getExpenseDefaults();
        if ($this->request->is('get') && $this->request->getQuery('expectation')) {
            $rule = $this->fetchTable('Expectations')->get((int)$this->request->getQuery('expectation'));
            $expense->title = $rule->title;
            $expense->supplier_id = $rule->supplier_id;
            $due = $this->request->getQuery('due');
            if (is_string($due) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $due)) {
                $expense->expense_date = new \Cake\I18n\Date($due);
            }
        }
        $expense->commission = $defaults['default_commission'];
        $selectedPeople = SettingsTable::resolveSelectedPersonIds(
            $defaults['default_split_person_ids'],
            $availablePersonIds
        );

        if ($this->request->is('post')) {
            $data = $this->request->getData();

            $data['expense_splits'] = $this->buildSplits($data);
            $selectedPeople = array_column($data['expense_splits'], 'person_id');

            // Če je označeno kot plačano, nastavi paid_date na danes
            if (!empty($data['is_paid']) && empty($data['paid_date'])) {
                $data['paid_date'] = date('Y-m-d');
            }

            $expense = $this->Expenses->patchEntity($expense, $data, [
                'associated' => ['ExpenseSplits']
            ]);

            if (!$data['expense_splits']) {
                $this->Flash->error(__('Select at least one person to split the expense.'));
            } elseif ($this->Expenses->save($expense)) {
                $this->Flash->success(__('The expense has been saved.'));
                return $this->redirect(['action' => 'index']);
            } else {
                $this->Flash->error(__('The expense could not be saved. Please try again.'));
            }
        }

        $categories = $this->Expenses->ExpenseCategories->find('list')->where(['is_active' => true])->order(['sort_order' => 'ASC']);
        $suppliers = $this->Expenses->Suppliers->find('list')->where(['is_active' => true])->order(['name' => 'ASC']);

        $this->set(compact('expense', 'people', 'categories', 'suppliers', 'selectedPeople'));
    }

    public function edit($id = null) {
        $expense = $this->Expenses->get($id, contain: ['ExpenseSplits']);

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();

            $data['expense_splits'] = $this->buildSplits($data);

            // Če je označeno kot plačano in še nima datuma plačila
            if (!empty($data['is_paid']) && empty($data['paid_date'])) {
                $data['paid_date'] = date('Y-m-d');
            }

            $expense = $this->Expenses->patchEntity($expense, $data, [
                'associated' => ['ExpenseSplits']
            ]);

            if (!$data['expense_splits']) {
                $this->Flash->error(__('Select at least one person to split the expense.'));
            } elseif ($this->replaceSplits($expense)) {
                $this->Flash->success(__('The expense has been updated.'));
                return $this->redirect(['action' => 'index']);
            } else {
                $this->Flash->error(__('The expense could not be updated. Please try again.'));
            }
        }

        $people = $this->Expenses->PaidBy->find('list');
        $categories = $this->Expenses->ExpenseCategories->find('list')->where(['is_active' => true])->order(['sort_order' => 'ASC']);
        $suppliers = $this->Expenses->Suppliers->find('list')->where(['is_active' => true])->order(['name' => 'ASC']);

        $selectedPeople = [];
        foreach ($expense->expense_splits as $split) {
            $selectedPeople[] = $split->person_id;
        }

        $this->set(compact('expense', 'people', 'categories', 'suppliers', 'selectedPeople'));
    }

    public function delete($id = null) {
        $this->request->allowMethod(['post', 'delete']);
        $expense = $this->Expenses->get($id);
        if ($this->Expenses->delete($expense)) {
            $this->Flash->success(__('Strošek je bil izbrisan.'));
        } else {
            $this->Flash->error(__('Stroška ni bilo mogoče izbrisati. Prosim poskusite ponovno.'));
        }
        return $this->redirect(['action' => 'index']);
    }

    /**
     * Equal shares for the checked people. Unchecked boxes submit "0".
     */
    private function buildSplits(array $data): array {
        $people = SettingsTable::normalizePersonIds((array)($data['split_people'] ?? []));

        return array_map(static fn(int $personId): array => [
            'person_id' => $personId,
            'share_ratio' => 1 / count($people),
        ], array_values($people));
    }

    /**
     * Old splits are removed only if the new ones are saved.
     */
    private function replaceSplits(\App\Model\Entity\Expense $expense): bool {
        return (bool)$this->Expenses->getConnection()->transactional(function () use ($expense) {
            $this->Expenses->ExpenseSplits->deleteAll(['expense_id' => $expense->id]);

            return $this->Expenses->save($expense) !== false;
        });
    }
}
