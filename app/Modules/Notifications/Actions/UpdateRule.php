<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Notifications\Exceptions\InvalidRule;
use App\Modules\Notifications\Models\NotificationRule;
use App\Support\Notifications\NotificationCatalog;
use Illuminate\Support\Facades\DB;

/**
 * Surcharge une règle par défaut pour l'organisation ($branchId null) ou une succursale.
 * Une succursale ne règle que destinataires, seuil, moment et activation ; une règle
 * obligatoire reste active.
 */
final readonly class UpdateRule
{
    private const array ORGANIZATION_FIELDS = [
        'recipients', 'channels', 'importance', 'timing', 'condition', 'all_branches',
        'group_minutes', 'escalate_after_hours', 'escalate_to_role', 'active',
    ];

    private const array BRANCH_FIELDS = ['recipients', 'timing', 'condition', 'group_minutes', 'active'];

    public function __construct(private NotificationCatalog $catalog) {}

    /**
     * @param  array<string, mixed>  $changes  champs de Rule::toArray()
     */
    public function handle(string $code, ?int $branchId, array $changes, ?int $updatedBy = null): NotificationRule
    {
        $default = $this->catalog->rule($code) ?? throw InvalidRule::unknown($code);

        $allowed = $branchId === null ? self::ORGANIZATION_FIELDS : self::BRANCH_FIELDS;
        $refused = array_diff(array_keys($changes), $allowed);
        if ($refused !== []) {
            throw InvalidRule::fields($code, array_values($refused));
        }
        if ($default->mandatory && ($changes['active'] ?? true) === false) {
            throw InvalidRule::mandatory($code);
        }

        // Valide en appliquant : un champ invalide serait ignoré silencieusement, on le refuse ici.
        $applied = $default->with($changes)->toArray();
        foreach ($changes as $field => $value) {
            if ($value !== null && $applied[$field] === $default->toArray()[$field] && $value !== $default->toArray()[$field]) {
                throw InvalidRule::fields($code, [$field]);
            }
        }

        return DB::transaction(function () use ($code, $branchId, $changes, $updatedBy): NotificationRule {
            $rule = NotificationRule::query()
                ->where('code', $code)
                ->where('branch_id', $branchId)
                ->lockForUpdate()
                ->first() ?? new NotificationRule(['code' => $code, 'branch_id' => $branchId, 'data' => []]);

            $rule->data = [...$rule->data, ...$changes];
            $rule->updated_by = $updatedBy;
            $rule->save();

            return $rule;
        });
    }
}
