<?php
declare(strict_types=1);

namespace App\Controller;

use App\Model\Table\SettingsTable;
use Cake\Event\EventInterface;

class SettingsController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

        $user = $this->Authentication->getIdentity();
        if ($user !== null && $user->role !== 'admin') {
            $this->Flash->error(__('You do not have permission to access this page.'));
            $event->setResult($this->redirect(['controller' => 'Dashboard', 'action' => 'index']));
        }
    }

    public function index()
    {
        $user = $this->Authentication->getIdentity();
        if (!$user) {
            return $this->redirect(['controller' => 'Users', 'action' => 'login']);
        }
        if ($user->role !== 'admin') {
            $this->Flash->error(__('You do not have permission to access this page.'));

            return $this->redirect(['controller' => 'Dashboard', 'action' => 'index']);
        }

        $people = $this->fetchTable('People')
            ->find('list')
            ->orderBy(['name' => 'ASC'])
            ->toArray();
        $availablePersonIds = array_map('intval', array_keys($people));

        $defaults = $this->Settings->getExpenseDefaults();
        $defaultCommission = $defaults['default_commission'];
        $selectedPeople = SettingsTable::resolveSelectedPersonIds(
            $defaults['default_split_person_ids'],
            $availablePersonIds
        );
        $errors = [];

        if ($this->request->is(['post', 'put', 'patch'])) {
            $data = $this->request->getData();

            $rawCommission = $data['default_commission'] ?? '';
            $normalizedCommission = is_scalar($rawCommission)
                ? str_replace(',', '.', trim((string)$rawCommission))
                : '';

            $rawSplitPeople = is_array($data['default_split_people'] ?? null)
                ? $data['default_split_people']
                : [];
            $candidateIds = SettingsTable::normalizePersonIds($rawSplitPeople);
            $selectedPeople = array_values(array_intersect($candidateIds, $availablePersonIds));

            if ($normalizedCommission === '' || !is_numeric($normalizedCommission) || (float)$normalizedCommission < 0) {
                $errors['default_commission'] = __('Default commission must be a non-negative number.');
                $defaultCommission = is_scalar($rawCommission) ? trim((string)$rawCommission) : '';
            } else {
                $defaultCommission = number_format((float)$normalizedCommission, 2, '.', '');
            }

            if (empty($selectedPeople)) {
                $errors['default_split_people'] = __('Please select at least one default person.');
            }

            if (empty($errors)) {
                if ($this->Settings->saveExpenseDefaults($defaultCommission, $selectedPeople)) {
                    $this->Flash->success(__('Default settings have been saved.'));

                    return $this->redirect(['action' => 'index']);
                }
                $this->Flash->error(__('Default settings could not be saved. Please try again.'));
            } else {
                $this->Flash->error(__('Please fix the highlighted errors and try again.'));
            }
        }

        $this->set(compact('defaultCommission', 'people', 'selectedPeople', 'errors'));
    }
}
