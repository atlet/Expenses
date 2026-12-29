<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * @link \App\Controller\ExpensesController
 */
class ExpensesControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.People', 'app.Expenses', 'app.ExpenseSplits'];

    protected function setUp(): void
    {
        parent::setUp();
        $people = $this->getTableLocator()->get('People');
        foreach ([2 => 'Borut', 3 => 'Izak'] as $id => $name) {
            $people->saveOrFail($people->newEntity(['id' => $id, 'name' => $name]));
        }
        $this->session(['Auth' => ['id' => 1]]);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    private function formData(array $splitPeople): array
    {
        return [
            'title' => 'Internet',
            'amount' => '15.00',
            'commission' => '0',
            'expense_date' => '2026-12-08',
            'paid_by_id' => 1,
            'split_people' => $splitPeople,
        ];
    }

    private function splits(int $expenseId): array
    {
        return $this->getTableLocator()->get('ExpenseSplits')->find()
            ->where(['expense_id' => $expenseId])
            ->orderBy(['person_id' => 'ASC'])
            ->all()
            ->combine('person_id', fn($split) => (float)$split->share_ratio)
            ->toArray();
    }

    public function testAddIgnoresUncheckedPeople(): void
    {
        $this->post('/expenses/add', $this->formData([1 => '1', 2 => '2', 3 => '0']));

        $this->assertRedirect();
        $id = $this->getTableLocator()->get('Expenses')->find()->where(['title' => 'Internet'])->firstOrFail()->id;
        $this->assertSame([1 => 0.5, 2 => 0.5], $this->splits($id));
    }

    public function testEditIgnoresUncheckedPeople(): void
    {
        $this->post('/expenses/edit/1', $this->formData([1 => '1', 2 => '2', 3 => '0']));

        $this->assertRedirect();
        $this->assertSame([1 => 0.5, 2 => 0.5], $this->splits(1));
    }

    public function testAddRequiresAPerson(): void
    {
        $this->post('/expenses/add', $this->formData([1 => '0', 2 => '0']));

        $this->assertResponseOk();
        $this->assertFalse($this->getTableLocator()->get('Expenses')->exists(['title' => 'Internet']));
    }

    public function testEditKeepsSplitsWhenNobodyIsSelected(): void
    {
        $before = $this->splits(1);
        $this->post('/expenses/edit/1', $this->formData([1 => '0', 2 => '0']));

        $this->assertResponseOk();
        $this->assertSame($before, $this->splits(1));
    }

    public function testEditKeepsSplitsWhenPersonDoesNotExist(): void
    {
        $before = $this->splits(1);
        $this->post('/expenses/edit/1', $this->formData([99 => '99']));

        $this->assertResponseOk();
        $this->assertSame($before, $this->splits(1));
    }
}
