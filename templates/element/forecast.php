<?php
$f = $forecast;
$url = ['controller' => 'Expectations', 'action' => 'index', '?' => ['month' => $f['ym']]];
?>
<section class="card mb-4">
    <div class="card-body">
        <h2 class="card-title"><?= $this->Html->link('Pričakovani stroški · ' . substr($f['ym'], 5) . '/' . substr($f['ym'], 0, 4), $url) ?></h2>
        <?php if ($f['total']): ?>
            <strong>Vneseno <?= $f['done'] ?> od <?= $f['total'] ?></strong>
            <?php if ($f['done'] === $f['total']): ?>
                <span class="text-success">✓ Vsi pričakovani stroški so vneseni.</span>
            <?php else: ?>
                · Pričakovanih še približno <?= number_format($f['remaining'], 2, ',', '.') ?> €
            <?php endif ?>
            <div class="progress my-3" aria-hidden="true">
                <?php foreach (['success' => $f['done'], 'danger' => $f['missing'], 'warning' => $f['total'] - $f['done'] - $f['missing']] as $color => $count): ?>
                    <div class="progress-bar bg-<?= $color ?>" style="width:<?= 100 * $count / $f['total'] ?>%"></div>
                <?php endforeach ?>
            </div>
            <?php if (empty($detail)): ?>
                <?php foreach ($f['rows'] as $row): ?>
                    <?php if (!$row['expense'] && !$row['skip']): ?>
                        <div><?= h($row['status'] . ' · ' . $row['title']) ?></div>
                    <?php endif ?>
                <?php endforeach ?>
            <?php endif ?>
        <?php else: ?>
            <p>Za ta mesec ni pričakovanih stroškov.</p>
        <?php endif ?>
        <?php if (empty($detail)): ?>
            <?= $this->Html->link('Pregled in predlogi ponavljanj →', $url, ['class' => 'btn btn-outline-primary mt-2']) ?>
        <?php endif ?>
    </div>
</section>
