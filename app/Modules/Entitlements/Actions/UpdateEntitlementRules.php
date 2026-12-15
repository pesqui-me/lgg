<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Data\PauseRules;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre les règles des abonnements d'une succursale (Réglages › Abonnements, direction) :
 * durée d'une pause, une pause par mois, exception médicale, demandes depuis le téléphone,
 * renouvellement en ligne, préventes, jours offerts par le gérant. Seuls les réglages qui
 * changent sont écrits, chacun avec son historique. Elles valent pour les pauses et ventes à
 * venir : rien de ce qui est déjà enregistré ne bouge.
 */
final readonly class UpdateEntitlementRules
{
    public function __construct(
        private UpdateSetting $update,
        private BranchRules $rules,
    ) {}

    /**
     * @param  bool|null  $renewOnline  null = inchangé
     * @param  int|null  $giftMax  null = inchangé
     *
     * @throws EntitlementRefused
     */
    public function handle(int $branchId, PauseRules $pause, int $presaleDays, ?int $by = null, ?bool $renewOnline = null, ?int $giftMax = null): void
    {
        $limit = BranchRules::LIMIT;
        if ($pause->min < 1 || $pause->min > $pause->max || $pause->max > $limit) {
            throw EntitlementRefused::because('rules_pause_range', ['limit' => $limit]);
        }
        if ($pause->medicalMax < $pause->max || $pause->medicalMax > $limit) {
            throw EntitlementRefused::because('rules_medical_max', ['max' => $pause->max, 'limit' => $limit]);
        }
        if ($presaleDays < 1 || $presaleDays > $limit) {
            throw EntitlementRefused::because('rules_presale', ['limit' => $limit]);
        }
        if ($giftMax !== null && ($giftMax < 0 || $giftMax > BranchRules::GIFT_LIMIT)) {
            throw EntitlementRefused::because('rules_gift', ['limit' => BranchRules::GIFT_LIMIT]);
        }

        $now = $this->rules->pause($branchId);
        $changes = array_filter([
            BranchRules::MIN => [$now->min, $pause->min],
            BranchRules::MAX => [$now->max, $pause->max],
            BranchRules::ONE_PER_MONTH => [$now->onePerMonth, $pause->onePerMonth],
            BranchRules::MEDICAL => [$now->medical, $pause->medical],
            BranchRules::MEDICAL_MAX => [$now->medicalMax, $pause->medicalMax],
            BranchRules::PHONE_REQUESTS => [$now->phoneRequests, $pause->phoneRequests],
            BranchRules::PRESALE => [$this->rules->presaleDays($branchId), $presaleDays],
            BranchRules::RENEW_ONLINE => [$this->rules->renewOnline($branchId), $renewOnline ?? $this->rules->renewOnline($branchId)],
            BranchRules::GIFT_MAX => [$this->rules->giftMax($branchId), $giftMax ?? $this->rules->giftMax($branchId)],
        ], fn (array $pair): bool => $pair[0] !== $pair[1]);

        DB::transaction(function () use ($changes, $branchId, $by): void {
            foreach ($changes as $key => [, $value]) {
                $this->update->handle($key, $value, SettingScope::Branch, $branchId, $by);
            }
        });
    }
}
