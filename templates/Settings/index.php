<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1><i class="ti ti-adjustments me-2"></i><?= __('Default Settings') ?></h1>
        <?= $this->Html->link(
            '<i class="fas fa-arrow-left me-2"></i>' . __('Back'),
            ['controller' => 'Dashboard', 'action' => 'index'],
            ['class' => 'btn btn-secondary', 'escape' => false]
        ) ?>
    </div>

    <div class="row">
        <div class="col-md-8 offset-md-2">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-sliders-h me-2"></i><?= __('New Expense Defaults') ?></h5>
                </div>
                <div class="card-body">
                    <?= $this->Form->create(null) ?>

                    <div class="mb-4">
                        <label for="default-commission" class="form-label fw-bold">
                            <i class="fas fa-percent me-2"></i><?= __('Default Commission') ?> (€)
                        </label>
                        <?= $this->Form->number('default_commission', [
                            'id' => 'default-commission',
                            'class' => 'form-control' . (isset($errors['default_commission']) ? ' is-invalid' : ''),
                            'step' => '0.01',
                            'min' => '0',
                            'value' => $defaultCommission,
                            'placeholder' => '0.00',
                            'required' => true,
                        ]) ?>
                        <?php if (isset($errors['default_commission'])): ?>
                            <div class="invalid-feedback d-block"><?= h($errors['default_commission']) ?></div>
                        <?php endif; ?>
                        <small class="text-muted">
                            <?= __('Automatically pre-filled in the Commission field when adding a new expense.') ?>
                        </small>
                    </div>

                    <div class="mb-4">
                        <label class="form-label fw-bold">
                            <i class="fas fa-users me-2"></i><?= __('Default Split People') ?>
                        </label>

                        <?php if (empty($people)): ?>
                            <div class="alert alert-warning mb-0">
                                <i class="fas fa-exclamation-triangle me-2"></i>
                                <?= __('No people exist yet. Please add at least one person first.') ?>
                                <div class="mt-2">
                                    <?= $this->Html->link(
                                        '<i class="fas fa-user-plus me-1"></i>' . __('Add Person'),
                                        ['controller' => 'People', 'action' => 'add'],
                                        ['class' => 'btn btn-sm btn-warning', 'escape' => false]
                                    ) ?>
                                </div>
                            </div>
                        <?php else: ?>
                            <div class="row">
                                <?php foreach ($people as $id => $name): ?>
                                    <div class="col-md-6 mb-2">
                                        <div class="form-check">
                                            <?= $this->Form->checkbox("default_split_people.{$id}", [
                                                'value' => $id,
                                                'id' => "default-split-{$id}",
                                                'class' => 'form-check-input',
                                                'checked' => in_array((int)$id, $selectedPeople, true),
                                            ]) ?>
                                            <label class="form-check-label" for="default-split-<?= (int)$id ?>">
                                                <?= h($name) ?>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if (isset($errors['default_split_people'])): ?>
                                <div class="invalid-feedback d-block"><?= h($errors['default_split_people']) ?></div>
                            <?php endif; ?>
                            <small class="text-muted d-block mt-1">
                                <?= __('At least one person must be selected. These people will be checked by default when adding a new expense.') ?>
                            </small>
                        <?php endif; ?>
                    </div>

                    <hr class="my-4">

                    <div class="d-flex gap-2 justify-content-end">
                        <?= $this->Html->link(
                            '<i class="fas fa-times me-2"></i>' . __('Cancel'),
                            ['controller' => 'Dashboard', 'action' => 'index'],
                            ['class' => 'btn btn-secondary', 'escape' => false]
                        ) ?>
                        <?= $this->Form->button(
                            '<i class="fas fa-save me-2"></i>' . __('Save Settings'),
                            [
                                'class' => 'btn btn-success',
                                'type' => 'submit',
                                'escape' => false,
                                'escapeTitle' => false,
                                'disabled' => empty($people),
                            ]
                        ) ?>
                    </div>

                    <?= $this->Form->end() ?>
                </div>
            </div>

            <div class="alert alert-info mt-4">
                <i class="fas fa-info-circle me-2"></i>
                <strong><?= __('Note') ?>:</strong>
                <?= __('These settings apply only when adding a new expense. Existing expenses and recurring expenses are not affected. Only administrators can access this page.') ?>
            </div>
        </div>
    </div>
</div>

<style>
    .form-check-input:checked {
        background-color: #198754;
        border-color: #198754;
    }

    .card {
        box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
    }
</style>
