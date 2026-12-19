<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\User;
use App\Service\Forecast;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;
use DateTimeImmutable;

class ExpectationsControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = ['app.People', 'app.Expenses'];

    public function testQuarterly(): void
    {
        $this->session(['Auth' => new User(['id' => 1, 'username' => 'admin', 'role' => 'admin', 'is_active' => true])]);
        $this->enableCsrfToken();
        $tables = $this->getTableLocator();
        $tables->get('ExpectationEntries')->deleteAll([]);
        $tables->get('Expectations')->deleteAll([]);
        $expenses = $tables->get('Expenses');
        foreach (['2026-05-30', '2026-08-31', '2026-11-30'] as $i => $date) {
            $expenses->saveOrFail($expenses->newEntity([
                'expense_date' => $date, 'title' => 'Voda', 'amount' => 10 + $i,
                'commission' => 1, 'paid_by_id' => 1,
            ]));
        }
        $service = new Forecast();
        $today = new DateTimeImmutable('2027-02-28');
        $s = $service->suggestions($today)[0];
        $this->assertSame(3, $s['period']);
        $this->assertSame(12.0, $s['estimate']);
        $url = '/expectations?month=2027-02';
        $this->post($url, ['op' => 'reject'] + $s);
        $this->assertSame([], $service->suggestions($today));
        $this->assertSame(0, $service->overview($today, $today)['total']);
        $rejected = $tables->get('Expectations')->find()->firstOrFail();
        $this->post($url, ['op' => 'restore', 'id' => $rejected->id]);
        $this->assertSame([$s], $service->suggestions($today));
        $this->post($url, ['op' => 'confirm'] + $s);
        $this->assertResponseCode(302);
        $this->get('/dashboard');
        $this->assertResponseOk();
        $this->assertResponseContains('Pričakovani stroški');
        $this->assertSame(4, $expenses->find()->count());
        $this->assertSame([], $service->suggestions($today));
        $this->assertSame(0, $service->overview($today->modify('first day of January 2027'), $today)['total']);
        $row = $service->overview($today, $today)['rows'][0];
        $this->assertSame('2027-02-28', $row['due']);
        $this->assertSame('Manjka', $row['status']);
        $this->get($url);
        $this->assertResponseOk();
        $this->assertResponseContains('Voda');
        $id = $row['rule']->id;
        $this->get('/expenses/add?expectation=' . $id . '&due=2027-02-28');
        $this->assertResponseOk();
        $this->assertResponseContains('value="Voda"');
        $this->assertResponseContains('value="2027-02-28"');
        $this->post($url, compact('id') + ['op' => 'skip']);
        $this->assertSame(0, $service->overview($today, $today)['total']);
        $this->post($url, compact('id') + ['op' => 'undo']);
        $expenses->updateAll(['title' => 'Voda', 'expense_date' => '2027-02-01'], ['id' => 1]);
        $this->assertSame(1, $service->overview($today, $today)['done']);
        $expenses->updateAll(['expense_date' => '2027-02-02'], ['id' => 2]);
        $this->assertSame('Preveri', $service->overview($today, $today)['rows'][0]['status']);
        $this->post($url, compact('id') + ['op' => 'link', 'expense_id' => 1]);
        $this->assertSame(1, $service->overview($today, $today)['done']);
        $expenses->deleteOrFail($expenses->get(1));
        $this->assertSame(2, $service->overview($today, $today)['rows'][0]['expense']->id);
        $expenses->deleteOrFail($expenses->get(2));
        $this->assertSame('Manjka', $service->overview($today, $today)['rows'][0]['status']);
        $this->post($url, compact('id') + ['op' => 'stop']);
        $this->assertSame(0, $service->overview($today, $today)['total']);
    }

    public function testSupplierMatchesChangingInvoiceNumbers(): void
    {
        $tables = $this->getTableLocator();
        $tables->get('ExpectationEntries')->deleteAll([]);
        $rules = $tables->get('Expectations');
        $rules->deleteAll([]);
        $suppliers = $tables->get('Suppliers');
        $supplier = $suppliers->saveOrFail($suppliers->newEntity(['name' => 'Test utility']));
        $rule = $rules->newEmptyEntity();
        $rule->set([
            'title' => 'Utility', 'supplier_id' => $supplier->id,
            'identity_key' => Forecast::key('Utility', $supplier->id),
            'period' => 1, 'day' => 31, 'estimate' => 15, 'start_month' => '2025-12',
        ]);
        $rules->saveOrFail($rule);
        $expenses = $tables->get('Expenses');
        $expenses->updateAll(['supplier_id' => $supplier->id, 'title' => '2012/26'], ['id' => 1]);
        $service = new Forecast();
        $date = new DateTimeImmutable('2025-12-19');
        $this->assertSame(1, $service->overview($date, $date)['done']);
        $second = $expenses->saveOrFail($expenses->newEntity([
            'title' => '2020/26', 'supplier_id' => $supplier->id, 'expense_date' => '2025-12-15',
            'amount' => 15, 'commission' => 0, 'paid_by_id' => 1,
        ]));
        $this->assertSame('Preveri', $service->overview($date, $date)['rows'][0]['status']);
        $expenses->deleteOrFail($second);
        $templates = $tables->get('RecurringExpenses');
        $template = $templates->newEmptyEntity();
        $template->set(['title' => 'Internet', 'amount' => 15, 'commission' => 0, 'paid_by_id' => 1,
            'day_of_month' => 1, 'is_active' => true, 'created' => new \Cake\I18n\DateTime('2025-10-01')]);
        $templates->saveOrFail($template);
        $expenses->updateAll(['recurring_expense_id' => $template->id, 'recurrence_month' => '2025-12-01'], ['id' => 1]);
        $result = $service->overview($date, $date);
        $this->assertSame(1, $result['total']);
        $this->assertSame(1, $result['done']);
    }
}
