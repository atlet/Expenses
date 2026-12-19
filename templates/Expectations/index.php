<?php
$f = $forecast;
$ym = $f['ym'];
$periods = [1 => 'Mesečno', 2 => 'Na 2 meseca', 3 => 'Na 3 mesece', 6 => 'Na 6 mesecev', 12 => 'Letno'];
$filter = (bool)$this->request->getQuery('missing');
$action = function ($label, $op, $id) use ($ym) {
    return $this->Form->postLink($label, ['action' => 'index', '?' => ['month' => $ym]], [
        'data' => compact('op', 'id'), 'class' => 'btn btn-sm ms-1',
    ]);
};
?>
<div class="container-xl py-4">
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach (['-1 month' => '← Prejšnji', 'now' => 'Ta mesec', '+1 month' => 'Naslednji →'] as $offset => $label): ?>
            <?= $this->Html->link($label, ['action' => 'index', '?' => [
                'month' => $offset === 'now' ? null : $month->modify($offset)->format('Y-m'),
                'missing' => (int)$filter,
            ]], ['class' => 'btn']) ?>
        <?php endforeach ?>
        <?= $this->Html->link($filter ? 'Prikaži vse' : 'Samo manjkajoči', ['action' => 'index', '?' => ['month' => $ym, 'missing' => (int)!$filter]], ['class' => 'btn btn-outline-primary']) ?>
    </div>
    <?= $this->element('forecast', ['forecast' => $f, 'detail' => true]) ?>
    <?php foreach ($f['rows'] as $r): ?>
        <?php
        if ($filter && !in_array($r['status'], ['Manjka', 'Preveri'], true)) {
            continue;
        }
        $rule = $r['rule'];
        $e = $r['expense'];
        $color = match ($r['status']) {
            'Vneseno' => 'success', 'Preskočeno' => 'secondary', 'Pričakovano' => 'warning', default => 'danger',
        };
        ?>
        <div class="card mb-2"><div class="card-body d-flex flex-wrap align-items-center gap-2">
            <div class="me-auto">
                <strong><?= h($r['title']) ?></strong>
                <?= h($suppliers[$rule?->supplier_id] ?? '') ?>
                <div class="text-secondary"><?= $periods[$r['period']] ?> · <?= h((new DateTimeImmutable($r['due']))->format('j. n. Y')) ?>
                    <?= $rule ? '' : ' · Samodejno' ?>
                </div>
            </div>
            <?= $e ? '' : '~' ?><?= number_format($r['amount'], 2, ',', '.') ?> €
            <span class="badge bg-<?= $color ?>-lt"><?= h($r['status']) ?></span>
            <?php if ($e): ?>
                <?= $this->Html->link('Odpri račun', ['controller' => 'Expenses', 'action' => 'view', $e->id]) ?>
            <?php endif ?>
            <?php if (!$rule): ?>
                <?= $this->Html->link('Predloge', ['controller' => 'RecurringExpenses', 'action' => 'index']) ?>
            <?php elseif ($r['skip'] || !empty($r['linked'])): ?>
                <?= $action($r['skip'] ? 'Razveljavi preskok' : 'Odstrani povezavo', 'undo', $rule->id) ?>
            <?php elseif (!$e): ?>
                <?= $this->Html->link('Vnesi strošek', ['controller' => 'Expenses', 'action' => 'add', '?' => ['expectation' => $rule->id, 'due' => $r['due']]], ['class' => 'btn btn-primary btn-sm']) ?>
                <?= $action('Preskoči ta mesec', 'skip', $rule->id) ?>
                <?php if ($f['available']): ?>
                    <details class="w-100"><summary>Poveži z obstoječim</summary>
                    <?= $this->Form->create(null, ['class' => 'd-flex gap-2 mt-2']) ?>
                    <input type="hidden" name="id" value="<?= $rule->id ?>">
                    <select class="form-select" name="expense_id" required>
                        <option value="">Izberi račun</option>
                        <?php foreach ($f['available'] as $option): ?>
                            <option value="<?= $option->id ?>"><?= h($option->expense_date->format('j. n.') . ' ' . $option->title . ' · ' . ($option->amount + $option->commission) . ' € #' . $option->id) ?></option>
                        <?php endforeach ?>
                    </select>
                    <button class="btn" name="op" value="link">Poveži</button>
                    <?= $this->Form->end() ?></details>
                <?php endif ?>
            <?php endif ?>
        </div></div>
    <?php endforeach ?>
    <h2 class="mt-4">Predlogi iz zgodovine (<?= count($suggestions) ?>)</h2>
    <p>Potrditev vključi spremljanje brez ustvarjanja računov. Podrobnosti lahko pred potrditvijo spremeniš.</p>
    <?php foreach ([...$suggestions, []] as $s): ?>
        <details class="card p-3 mb-2">
            <summary><?= $s ? h($s['title'] . ' · ' . ($suppliers[$s['supplier_id']] ?? '') . ' · ' . $periods[$s['period']] . ' · ~' . number_format($s['estimate'], 2, ',', '.') . ' €') : '+ Dodaj ročno' ?></summary>
            <?= $this->Form->create(null, ['class' => 'row g-2 mt-2 align-items-end']) ?>
            <?php foreach ([
                'title' => ['Naziv', 'text', ''],
                'supplier_id' => ['Dobavitelj', ['' => 'Brez dobavitelja'] + $suppliers, ''],
                'period' => ['Ponavljanje', $periods, 1],
                'start_month' => ['Prvi mesec', 'month', $ym],
                'day' => ['Dan', 'number', 1],
                'estimate' => ['Ocena s provizijo (€)', 'number', 0],
            ] as $name => [$label, $type, $default]): ?>
                <label class="col-md-3"><?= $label ?>
                    <?php if (is_array($type)): ?>
                        <?= $this->Form->select($name, $type, ['value' => $s[$name] ?? $default, 'class' => 'form-select']) ?>
                    <?php else: ?>
                        <input required class="form-control" name="<?= $name ?>" type="<?= $type ?>" value="<?= h($s[$name] ?? $default) ?>"
                            <?= $name === 'day' ? 'min="1" max="31"' : ($name === 'estimate' ? 'min="0" step="0.01"' : '') ?>>
                    <?php endif ?>
                </label>
            <?php endforeach ?>
            <div class="col-auto">
                <button class="btn btn-primary" name="op" value="confirm">Potrdi</button>
                <?php if ($s): ?><button class="btn" name="op" value="reject">Zavrni</button><?php endif ?>
            </div>
            <?= $this->Form->end() ?>
        </details>
    <?php endforeach ?>
    <h2 class="mt-4">Upravljanje spremljanja</h2>
    <?php foreach ($allRules as $rule): ?>
        <div class="mb-2"><?= h($rule->title . ' ' . ($suppliers[$rule->supplier_id] ?? '') . ' · ' . $periods[$rule->period]) ?>
            <?php if ($rule->rejected): ?>
                · Zavrnjeno <?= $action('Obnovi predlog', 'restore', $rule->id) ?>
            <?php elseif ($rule->end_month): ?>
                · Ustavljeno od <?= h($rule->end_month) ?> <?= $action('Nadaljuj', 'resume', $rule->id) ?>
            <?php else: ?>
                <?= $action('Prenehaj spremljati od ' . $ym, 'stop', $rule->id) ?>
            <?php endif ?>
        </div>
    <?php endforeach ?>
</div>
