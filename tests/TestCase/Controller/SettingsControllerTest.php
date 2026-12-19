<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\User;
use App\Model\Table\SettingsTable;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

class SettingsControllerTest extends TestCase
{
    use IntegrationTestTrait;

    protected array $fixtures = [
        'app.People',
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

    public function testUnauthenticatedUserIsRedirectedToLogin(): void
    {
        $this->get('/settings');
        $this->assertRedirectContains('/users/login');
    }

    public function testRegularUserCannotViewOrModifySettings(): void
    {
        $this->loginAs('user');

        $this->get('/settings');
        $this->assertRedirect(['controller' => 'Dashboard', 'action' => 'index']);
        $this->assertFlashMessage('You do not have permission to access this page.');

        $this->enableCsrfToken();
        $this->post('/settings', [
            'default_commission' => '2.50',
            'default_split_people' => [1 => '1', 2 => '0', 3 => '0'],
        ]);
        $this->assertRedirect(['controller' => 'Dashboard', 'action' => 'index']);
        $this->assertSame(0, $this->getTableLocator()->get('Settings')->find()->count());
    }

    public function testAdminCanViewAndSaveDefaultSettings(): void
    {
        $this->loginAs('admin');

        $this->get('/settings');
        $this->assertResponseOk();
        $this->assertResponseContains('name="default_commission"');
        $this->assertResponseContains('name="default_split_people[1]"');
        $this->assertResponseContains('name="default_split_people[2]"');
        $this->assertResponseContains('name="default_split_people[3]"');

        $this->enableCsrfToken();
        $this->post('/settings', [
            'default_commission' => '1,50',
            'default_split_people' => [1 => '1', 2 => '0', 3 => '3'],
        ]);
        $this->assertRedirect(['controller' => 'Settings', 'action' => 'index']);

        /** @var SettingsTable $settings */
        $settings = $this->getTableLocator()->get('Settings');
        $defaults = $settings->getExpenseDefaults();
        $this->assertSame('1.50', $defaults['default_commission']);
        $this->assertSame([1, 3], $defaults['default_split_person_ids']);
    }

    public function testValidationRejectsNegativeAndInvalidCommission(): void
    {
        $this->loginAs('admin');
        $this->enableCsrfToken();

        $this->post('/settings', [
            'default_commission' => '-0.50',
            'default_split_people' => [1 => '1'],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Default commission must be a non-negative number.');
        $this->assertSame(0, $this->getTableLocator()->get('Settings')->find()->count());

        $this->post('/settings', [
            'default_commission' => 'abc',
            'default_split_people' => [1 => '1'],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Default commission must be a non-negative number.');
        $this->assertSame(0, $this->getTableLocator()->get('Settings')->find()->count());
    }

    public function testValidationRejectsEmptyOrInvalidPeopleSelection(): void
    {
        /** @var SettingsTable $settings */
        $settings = $this->getTableLocator()->get('Settings');
        $this->assertTrue($settings->saveExpenseDefaults('0.80', [1, 2]));

        $this->loginAs('admin');
        $this->enableCsrfToken();

        $this->post('/settings', [
            'default_commission' => '3.00',
            'default_split_people' => [1 => '0', 2 => '0', 3 => '0'],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Please select at least one default person.');

        $this->post('/settings', [
            'default_commission' => '3.00',
            'default_split_people' => [999 => '999'],
        ]);
        $this->assertResponseOk();
        $this->assertResponseContains('Please select at least one default person.');

        // Existing saved settings remain unchanged
        $defaults = $settings->getExpenseDefaults();
        $this->assertSame('0.80', $defaults['default_commission']);
        $this->assertSame([1, 2], $defaults['default_split_person_ids']);
    }

    public function testNonExistentPersonIdsAreStrippedWhenValidPersonRemains(): void
    {
        $this->loginAs('admin');
        $this->enableCsrfToken();

        $this->post('/settings', [
            'default_commission' => '0.45',
            'default_split_people' => [1 => '0', 2 => '2', 999 => '999'],
        ]);
        $this->assertRedirect(['controller' => 'Settings', 'action' => 'index']);

        /** @var SettingsTable $settings */
        $settings = $this->getTableLocator()->get('Settings');
        $defaults = $settings->getExpenseDefaults();
        $this->assertSame('0.45', $defaults['default_commission']);
        $this->assertSame([2], $defaults['default_split_person_ids']);
    }
}
