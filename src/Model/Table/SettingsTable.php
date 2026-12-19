<?php
declare(strict_types=1);

namespace App\Model\Table;

use Cake\ORM\RulesChecker;
use Cake\ORM\Table;
use Cake\Validation\Validator;

class SettingsTable extends Table
{
    public const KEY_DEFAULT_COMMISSION = 'default_commission';
    public const KEY_DEFAULT_SPLIT_PERSON_IDS = 'default_split_person_ids';

    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('settings');
        $this->setDisplayField('setting_key');
        $this->setPrimaryKey('id');

        $this->addBehavior('Timestamp');
    }

    public function validationDefault(Validator $validator): Validator
    {
        $validator
            ->integer('id')
            ->allowEmptyString('id', null, 'create');

        $validator
            ->scalar('setting_key')
            ->maxLength('setting_key', 100)
            ->requirePresence('setting_key', 'create')
            ->notEmptyString('setting_key')
            ->add('setting_key', 'unique', ['rule' => 'validateUnique', 'provider' => 'table']);

        $validator
            ->scalar('setting_value')
            ->allowEmptyString('setting_value');

        return $validator;
    }

    public function buildRules(RulesChecker $rules): RulesChecker
    {
        $rules->add($rules->isUnique(['setting_key']), ['errorField' => 'setting_key']);

        return $rules;
    }

    /**
     * Returns global defaults used when adding a new expense.
     *
     * @return array{default_commission: string, default_split_person_ids: array<int>|null}
     */
    public function getExpenseDefaults(): array
    {
        $rows = $this->find()
            ->select(['setting_key', 'setting_value'])
            ->where([
                'setting_key IN' => [
                    self::KEY_DEFAULT_COMMISSION,
                    self::KEY_DEFAULT_SPLIT_PERSON_IDS,
                ],
            ])
            ->enableHydration(false)
            ->all();

        $map = [];
        foreach ($rows as $row) {
            $map[$row['setting_key']] = $row['setting_value'];
        }

        $commission = '0.00';
        if (isset($map[self::KEY_DEFAULT_COMMISSION]) && is_numeric($map[self::KEY_DEFAULT_COMMISSION])) {
            $numeric = (float)$map[self::KEY_DEFAULT_COMMISSION];
            if ($numeric >= 0) {
                $commission = number_format($numeric, 2, '.', '');
            }
        }

        $splitPersonIds = null;
        if (array_key_exists(self::KEY_DEFAULT_SPLIT_PERSON_IDS, $map) && is_string($map[self::KEY_DEFAULT_SPLIT_PERSON_IDS])) {
            $decoded = json_decode($map[self::KEY_DEFAULT_SPLIT_PERSON_IDS], true);
            if (is_array($decoded)) {
                $filtered = self::normalizePersonIds($decoded);
                if (!empty($filtered)) {
                    $splitPersonIds = $filtered;
                }
            }
        }

        return [
            'default_commission' => $commission,
            'default_split_person_ids' => $splitPersonIds,
        ];
    }

    /**
     * Resolves default selected person IDs against the currently existing people IDs.
     * Falls back to all existing people IDs when not configured or when none of the configured IDs exist anymore.
     *
     * @param array<int>|null $configuredIds
     * @param array<int> $availableIds
     * @return array<int>
     */
    public static function resolveSelectedPersonIds(?array $configuredIds, array $availableIds): array
    {
        $availableIds = self::normalizePersonIds($availableIds);
        if ($configuredIds === null) {
            return $availableIds;
        }

        $selected = array_values(array_intersect(self::normalizePersonIds($configuredIds), $availableIds));

        return !empty($selected) ? $selected : $availableIds;
    }

    /**
     * Saves default commission and default split person IDs in a single transaction.
     *
     * @param string $commission Non-negative numeric string (dot decimal separator)
     * @param array<mixed> $personIds
     * @return bool
     */
    public function saveExpenseDefaults(string $commission, array $personIds): bool
    {
        if (!is_numeric($commission) || (float)$commission < 0) {
            return false;
        }

        $normalizedIds = self::normalizePersonIds($personIds);
        if (empty($normalizedIds)) {
            return false;
        }

        $formattedCommission = number_format((float)$commission, 2, '.', '');
        $encodedIds = json_encode($normalizedIds);
        if ($encodedIds === false) {
            return false;
        }

        $connection = $this->getConnection();

        return (bool)$connection->transactional(function () use ($formattedCommission, $encodedIds): bool {
            return $this->setValue(self::KEY_DEFAULT_COMMISSION, $formattedCommission)
                && $this->setValue(self::KEY_DEFAULT_SPLIT_PERSON_IDS, $encodedIds);
        });
    }

    /**
     * Inserts or updates a single setting value by key.
     */
    public function setValue(string $key, ?string $value): bool
    {
        $entity = $this->find()
            ->where(['setting_key' => $key])
            ->first();

        if ($entity === null) {
            $entity = $this->newEmptyEntity();
            $entity->setting_key = $key;
        }

        $entity->setting_value = $value;

        return (bool)$this->save($entity);
    }

    /**
     * Converts raw checkbox values (which may contain "0" for unchecked checkboxes) to unique positive integer IDs.
     *
     * @param array<mixed> $rawIds
     * @return array<int>
     */
    public static function normalizePersonIds(array $rawIds): array
    {
        $ids = [];
        foreach ($rawIds as $value) {
            if (is_int($value) || (is_string($value) && ctype_digit($value))) {
                $intVal = (int)$value;
                if ($intVal > 0) {
                    $ids[$intVal] = $intVal;
                }
            }
        }

        return array_values($ids);
    }
}
