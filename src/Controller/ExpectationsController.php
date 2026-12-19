<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\Forecast;
use App\Service\RecurringExpenseGenerator;
use Cake\Http\Exception\BadRequestException;
use DateTimeImmutable;

class ExpectationsController extends AppController
{
    private function month(mixed $value): string
    {
        if (!is_string($value) || !preg_match('/^[1-9]\d{3}-(0[1-9]|1[012])$/D', $value)) {
            throw new BadRequestException();
        }

        return $value;
    }

    public function index()
    {
        $today = (new RecurringExpenseGenerator())->today();
        $ym = $this->month($this->request->getQuery('month', $today->format('Y-m')));
        $month = new DateTimeImmutable($ym . '-01', $today->getTimezone());
        $service = new Forecast();
        $forecast = $service->overview($month, $today);
        $rules = $this->fetchTable('Expectations');
        $suppliers = $this->fetchTable('Suppliers')->find('list')->orderBy(['name' => 'ASC'])->toArray();
        if ($this->request->is('post')) {
            $data = $this->request->getData();
            $op = $data['op'] ?? '';
            if (in_array($op, ['confirm', 'reject'], true)) {
                $title = trim((string)$data['title']);
                $supplier = (int)$data['supplier_id'] ?: null;
                $key = Forecast::key($title, $supplier);
                $period = (int)$data['period'];
                $day = (int)$data['day'];
                if (!$title || mb_strlen($title) > 255 || ($supplier && !isset($suppliers[$supplier]))
                    || !in_array($period, Forecast::PERIODS, true) || $day < 1 || $day > 31
                    || !is_numeric($data['estimate']) || $data['estimate'] < 0) {
                    throw new BadRequestException();
                }
                if ($rules->exists(['identity_key' => $key])
                    || isset($service->automaticTitles()[Forecast::key($title, null)])) {
                    $this->Flash->error('Ta strošek je že na seznamu spremljanja ali med zavrnjenimi.');
                } else {
                    $rule = $rules->newEmptyEntity();
                    $rule->set([
                        'title' => $title, 'supplier_id' => $supplier, 'identity_key' => $key,
                        'period' => $period, 'day' => $day, 'estimate' => round((float)$data['estimate'], 2),
                        'start_month' => $this->month($data['start_month']), 'rejected' => $op === 'reject',
                    ]);
                    $rules->saveOrFail($rule);
                    $this->Flash->success($rule->rejected ? 'Predlog zavrnjen.' : 'Spremljanje vključeno.');
                }
            } else {
                $rule = $rules->get((int)($data['id'] ?? 0));
                if ($op === 'restore' && $rule->rejected) {
                    $rules->deleteOrFail($rule);
                } elseif ($op === 'resume' && $rule->end_month) {
                    $rule->end_month = null;
                    $rules->saveOrFail($rule);
                } elseif ($op === 'stop' && !$rule->rejected) {
                    $rule->end_month = $ym;
                    $rules->saveOrFail($rule);
                } else {
                    $entries = $this->fetchTable('ExpectationEntries');
                    $entry = $entries->find()->where(['expectation_id' => $rule->id, 'month' => $ym])->first();
                    $row = null;
                    foreach ($forecast['rows'] as $candidate) {
                        if ($candidate['rule']?->id === $rule->id) {
                            $row = $candidate;
                        }
                    }
                    $expenseId = (int)($data['expense_id'] ?? 0);
                    if ($op === 'undo' && $entry) {
                        $entries->deleteOrFail($entry);
                    } elseif ($row && !$row['expense'] && ($op === 'skip'
                        || ($op === 'link' && isset($forecast['available'][$expenseId])))) {
                        $entry ??= $entries->newEmptyEntity();
                        $entry->expectation_id = $rule->id;
                        $entry->month = $ym;
                        $entry->expense_id = $op === 'link' ? $expenseId : null;
                        $entries->getConnection()->transactional(function () use ($entries, $entry, $forecast) {
                            if (isset($forecast['stale'][$entry->expense_id])) {
                                $entries->deleteOrFail($forecast['stale'][$entry->expense_id]);
                            }
                            $entries->saveOrFail($entry);
                        });
                    } else {
                        throw new BadRequestException();
                    }
                }
            }

            return $this->redirect(['action' => 'index', '?' => ['month' => $ym]]);
        }
        $suggestions = $service->suggestions($today);
        $allRules = $rules->find()->orderBy(['title' => 'ASC']);
        $this->set(compact('month', 'forecast', 'suggestions', 'suppliers', 'allRules'));
    }
}
