<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\User;
use App\Model\Table\SettingsTable;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class ExpenseDefaultsIntegrationTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.People',
        'app.Expenses',
        'app.ExpenseSplits',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->getTableLocator()->get('Settings')->deleteAll([]);

        $people = $this->getTableLocator()->get('People');
        foreach ([2 => 'Ana Novak', 3 => 'Miha Kovač'] as $id => $name) {
            if (!$people->exists(['id' => $id])) {
                $person = $people->newEmptyEntity();
                $person->id = $id;
                $person->name = $name;
                $people->saveOrFail($person);
            }
        }
    }

    private function loginAs(string $role): void
    {
        $user = new User([
            'id' => $role === 'admin' ? 1 : 2,
            'username' => $role === 'admin' ? 'admin' : 'member',
            'first_name' => $role === 'admin' ? 'Admin' : 'Regular',
            'last_name' => 'User',
            'role' => $role,
            'is_active' => true,
        ]);
        $this->session(['Auth' => $user]);
    }

    private function isPersonChecked(int $personId): bool
    {
        $body = (string)$this->_response->getBody();

        return (bool)preg_match(
            '/<input\b(?=[^>]*\bid="split-' . $personId . '")(?=[^>]*\bchecked="checked")[^>]*>/',
            $body
        );
    }

    private function commissionInputValue(): ?string
    {
        $body = (string)$this->_response->getBody();
        if (!preg_match('/<input\b(?=[^>]*\bname="commission")[^>]*>/', $body, $matches)) {
            return null;
        }
        if (preg_match('/\bvalue="([^"]*)"/', $matches[0], $valMatches)) {
            return $valMatches[1];
        }

        return null;
    }

    public function testAddFormUsesAllPeopleAndZeroCommissionWhenUnconfigured(): void
    {
        $this->loginAs('user');

        $this->get('/expenses/add');
        $this->assertResponseOk();
        $this->assertSame('0.00', $this->commissionInputValue());
        $this->assertTrue($this->isPersonChecked(1));
        $this->assertTrue($this->isPersonChecked(2));
        $this->assertTrue($this->isPersonChecked(3));
        $this->assertResponseNotContains('/settings');
    }

    public function testSidebarShowsSettingsLinkOnlyToAdmin(): void
    {
        $this->loginAs('admin');

        $this->get('/expenses/add');
        $this->assertResponseOk();
        $this->assertResponseContains('/settings');
    }

    public function testAddFormUsesConfiguredDefaultsAndSavesOnlyCheckedPeople(): void
    {
        /** @var SettingsTable $settings */
        $settings = $this->getTableLocator()->get('Settings');
        $this->assertTrue($settings->saveExpenseDefaults('1.75', [1, 3]));

        $this->loginAs('user');

        $this->get('/expenses/add');
        $this->assertResponseOk();
        $this->assertSame('1.75', $this->commissionInputValue());
        $this->assertTrue($this->isPersonChecked(1));
        $this->assertFalse($this->isPersonChecked(2));
        $this->assertTrue($this->isPersonChecked(3));

        $this->enableCsrfToken();
        $this->post('/expenses/add', [
            'title' => 'Elektrika',
            'amount' => '100.00',
            'commission' => '1.75',
            'expense_date' => '2026-12-19',
            'paid_by_id' => 1,
            'split_people' => [1 => '1', 2 => '0', 3 => '3'],
            'is_paid' => '0',
        ]);
        $this->assertRedirect(['controller' => 'Expenses', 'action' => 'index']);

        $expense = $this->getTableLocator()->get('Expenses')
            ->find()
            ->where(['title' => 'Elektrika'])
            ->contain(['ExpenseSplits'])
            ->firstOrFail();

        $this->assertSame('1.75', number_format((float)$expense->commission, 2, '.', ''));
        $splitPersonIds = array_map(
            static fn($split): int => (int)$split->person_id,
            $expense->expense_splits
        );
        sort($splitPersonIds);
        $this->assertSame([1, 3], $splitPersonIds);
        foreach ($expense->expense_splits as $split) {
            $this->assertEqualsWithDelta(0.5, (float)$split->share_ratio, 0.0001);
        }
    }

    public function testDeletedDefaultPeopleFallbackToAllRemainingPeople(): void
    {
        /** @var SettingsTable $settings */
        $settings = $this->getTableLocator()->get('Settings');
        $this->assertTrue($settings->saveExpenseDefaults('2.00', [999]));

        $this->loginAs('user');
        $this->get('/expenses/add');
        $this->assertResponseOk();
        $this->assertSame('2.00', $this->commissionInputValue());
        $this->assertTrue($this->isPersonChecked(1));
        $this->assertTrue($this->isPersonChecked(2));
        $this->assertTrue($this->isPersonChecked(3));
    }

    public function testEditFormPreservesExistingExpenseValues(): void
    {
        /** @var SettingsTable $settings */
        $settings = $this->getTableLocator()->get('Settings');
        $this->assertTrue($settings->saveExpenseDefaults('9.99', [2, 3]));

        $this->loginAs('user');
        $this->get('/expenses/edit/1');
        $this->assertResponseOk();
        $this->assertSame('1.5', $this->commissionInputValue());
        $this->assertTrue($this->isPersonChecked(1));
        $this->assertFalse($this->isPersonChecked(2));
        $this->assertFalse($this->isPersonChecked(3));
    }
}
