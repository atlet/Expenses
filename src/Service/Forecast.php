<?php
declare(strict_types=1);

namespace App\Service;

use Cake\ORM\Locator\LocatorAwareTrait;
use DateTimeImmutable;

class Forecast
{
    use LocatorAwareTrait;

    public const PERIODS = [1, 2, 3, 6, 12];

    public static function key(string $title, ?int $supplier): string
    {
        return ($supplier ?? 0) . '|' . mb_strtolower(trim($title));
    }

    private function distance(string $a, string $b): int
    {
        return ((int)substr($a, 0, 4) - (int)substr($b, 0, 4)) * 12
            + (int)substr($a, 5) - (int)substr($b, 5);
    }

    public function automaticTitles(): array
    {
        $titles = [];
        foreach ($this->fetchTable('RecurringExpenses')->find()->where(['is_active' => true]) as $item) {
            $titles[self::key($item->title, null)] = true;
        }

        return $titles;
    }

    public function suggestions(DateTimeImmutable $today): array
    {
        $blocked = $this->fetchTable('Expectations')->find()->all()->indexBy('identity_key')->toArray();
        $automatic = $this->automaticTitles();
        $history = $this->fetchTable('Expenses')->find()->where([
            'expense_date >=' => $today->modify('first day of this month')->modify('-24 months')->format('Y-m-d'),
            'expense_date <=' => $today->format('Y-m-d'),
            'recurring_expense_id IS' => null,
        ])->orderBy(['expense_date' => 'DESC', 'id' => 'DESC']);
        $groups = [];
        foreach ($history as $expense) {
            $key = self::key($expense->title, $expense->supplier_id);
            if (!isset($blocked[$key]) && !isset($automatic[self::key($expense->title, null)])) {
                $groups[$key][$expense->expense_date->format('Y-m')][] = $expense;
            }
        }
        $result = [];
        foreach ($groups as $months) {
            $dates = array_keys($months);
            for ($i = 0; $i + 2 < count($dates); $i++) {
                $period = $this->distance($dates[$i], $dates[$i + 1]);
                if (!in_array($period, self::PERIODS, true)
                    || $period !== $this->distance($dates[$i + 1], $dates[$i + 2])) {
                    continue;
                }
                $samples = array_slice($months, 0, 3);
                if (max(array_map('count', $samples)) > 1) {
                    continue;
                }
                $days = [];
                $total = 0;
                foreach ($samples as [$e]) {
                    $days[] = (int)$e->expense_date->format('d');
                    $total += $e->amount + $e->commission;
                }
                sort($days);
                $last = $months[$dates[0]][0];
                $result[] = [
                    'title' => $last->title, 'supplier_id' => $last->supplier_id,
                    'period' => $period, 'day' => $days[1], 'estimate' => round($total / 3, 2),
                    'start_month' => $dates[$i + 2],
                ];
                break;
            }
        }

        return $result;
    }

    public function overview(DateTimeImmutable $month, DateTimeImmutable $today): array
    {
        $ym = $month->format('Y-m');
        $expenses = $this->fetchTable('Expenses');
        $available = $expenses->find()->where([
            'expense_date >=' => $ym . '-01', 'expense_date <=' => $month->format('Y-m-t'),
            'recurring_expense_id IS' => null,
        ])->all()->indexBy('id')->toArray();
        $rows = [];
        $generator = new RecurringExpenseGenerator();
        $generator->setTableLocator($this->getTableLocator());
        $auto = [];
        $autoBySupplier = [];
        // Templates have no supplier field. Use the most recent linked invoice
        // with a supplier to recognise the same bill under its historical name.
        $supplierByTemplate = [];
        $history = $expenses->find()->select(['recurring_expense_id', 'supplier_id'])
            ->where(['recurring_expense_id IS NOT' => null, 'supplier_id IS NOT' => null])
            ->orderBy(['expense_date' => 'DESC', 'id' => 'DESC']);
        foreach ($history as $past) {
            $supplierByTemplate[$past->recurring_expense_id] ??= $past->supplier_id;
        }
        foreach ($this->fetchTable('RecurringExpenses')->find()->where(['is_active' => true]) as $item) {
            if ($item->created && $item->created->format('Y-m') > $ym) {
                continue;
            }
            $auto[self::key($item->title, null)] = true;
            $status = $generator->monthlyStatus($item, $month);
            $id = $status['expense_id'];
            $invoice = $id ? $expenses->get($id) : null;
            $supplier = $invoice?->supplier_id ?? $supplierByTemplate[$item->id] ?? null;
            if ($supplier) {
                $autoBySupplier[$supplier][] = (int)round(100 * ($item->amount + $item->commission));
            }
            unset($available[$id]);
            $rows[] = [
                'rule' => null, 'title' => $item->title, 'period' => 1,
                'day' => $item->day_of_month, 'estimate' => $item->amount + $item->commission,
                'expense' => $invoice,
                'review' => $status['status'] === 'ambiguous', 'skip' => false,
            ];
        }
        $entries = $this->fetchTable('ExpectationEntries')->find()->where(['month' => $ym])
            ->all()->indexBy('expectation_id')->toArray();
        $linked = [];
        foreach ($entries as $key => $entry) {
            if (isset($available[$entry->expense_id])) {
                $linked[$key] = $available[$entry->expense_id];
                unset($available[$entry->expense_id]);
            }
        }
        // An edited expense can move out of the month of its original link.
        $stale = [];
        if ($available) {
            $otherEntries = $this->fetchTable('ExpectationEntries')->find()->where([
                'month !=' => $ym, 'expense_id IN' => array_keys($available),
            ]);
            foreach ($otherEntries as $entry) {
                $stale[$entry->expense_id] = $entry;
            }
        }
        $matches = [];
        $bySupplier = [];
        foreach ($available as $expense) {
            if ($expense->supplier_id) {
                $bySupplier[$expense->supplier_id][] = $expense;
            }
            $matches[self::key($expense->title, $expense->supplier_id)][] = $expense;
        }
        $rules = $this->fetchTable('Expectations')->find()->where(['rejected' => false])->all();
        $supplierCounts = [];
        foreach ($rules as $rule) {
            if ($rule->supplier_id && $rule->start_month <= $ym && (!$rule->end_month || $ym < $rule->end_month)) {
                $supplierCounts[$rule->supplier_id] = ($supplierCounts[$rule->supplier_id] ?? 0) + 1;
            }
        }
        foreach ($rules as $rule) {
            $delta = $this->distance($ym, $rule->start_month);
            if ($delta < 0 || $delta % $rule->period || ($rule->end_month && $ym >= $rule->end_month)
                || isset($auto[self::key($rule->title, null)])) {
                continue;
            }
            $supplier = $rule->supplier_id;
            $unique = $supplier && ($supplierCounts[$supplier] ?? 0) === 1;
            $automatic = $autoBySupplier[$supplier] ?? [];
            $options = $matches[$rule->identity_key] ?? [];
            // Count a unique automatic bill only once, preserving explicit links.
            if ($unique && !$options && !isset($entries[$rule->id])
                && $automatic === [(int)round(100 * $rule->estimate)]) {
                continue;
            }
            $skip = isset($entries[$rule->id]) && $entries[$rule->id]->expense_id === null;
            if (!$options && $unique && !$automatic) {
                $options = $bySupplier[$supplier] ?? [];
            }
            $expense = $linked[$rule->id] ?? (count($options) === 1 ? $options[0] : null);
            if ($expense && !$skip) {
                unset($available[$expense->id]);
            }
            $rows[] = [
                'linked' => isset($linked[$rule->id]), 'rule' => $rule, 'title' => $rule->title, 'period' => $rule->period,
                'day' => $rule->day, 'estimate' => $rule->estimate,
                'expense' => $skip ? null : $expense, 'skip' => $skip,
                'review' => !$expense && count($options) > 1,
            ];
        }
        $total = $done = $missing = $remaining = 0;
        foreach ($rows as &$row) {
            $due = $ym . '-' . sprintf('%02d', min($row['day'], (int)$month->format('t')));
            $row['due'] = $due;
            $e = $row['expense'];
            $row['amount'] = $e ? $e->amount + $e->commission : $row['estimate'];
            $row['status'] = match (true) {
                $row['skip'] => 'Preskočeno',
                $e !== null => 'Vneseno',
                $row['review'] => 'Preveri',
                $due <= $today->format('Y-m-d') => 'Manjka',
                default => 'Pričakovano',
            };
            if (!$row['skip']) {
                $total++;
                if ($e) {
                    $done++;
                } else {
                    $remaining += $row['amount'];
                    $missing += (int)in_array($row['status'], ['Manjka', 'Preveri'], true);
                }
            }
        }
        unset($row);
        usort($rows, fn($a, $b) => $a['due'] <=> $b['due']);

        return compact('rows', 'total', 'done', 'missing', 'remaining', 'available', 'ym', 'stale');
    }
}
