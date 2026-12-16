<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Finance\Data\ApprovalDecision;
use App\Modules\Finance\Enums\ApprovalLevel;
use App\Modules\Finance\Enums\CategoryApproval;
use App\Modules\Finance\Models\Category;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Money\Money;

/**
 * Qui accorde une dépense (Réglages › Trésorerie) : trois paliers par salle, chacun en « payer puis
 * valider » ou « demander avant », un interrupteur, et des exceptions par catégorie.
 * Sous le premier seuil : rien à accorder ; jusqu'au second : le gérant ; au-delà : la direction.
 */
final readonly class ApprovalRules
{
    /** Interrupteur des paliers (les exceptions de catégorie restent valables). */
    public const string ON = 'finance.approval_on';

    /** Sous ce montant : rien à accorder. */
    public const string FREE_BELOW = 'finance.approval_free_below';

    /** Jusqu'à ce montant : le gérant ; au-delà : la direction. */
    public const string MANAGER_TO = 'finance.approval_manager_to';

    /** Palier du gérant : demander avant de payer (sinon payer puis valider). */
    public const string MID_BEFORE = 'finance.approval_mid_before';

    /** Palier de la direction : demander avant de payer (sinon payer puis valider). */
    public const string HIGH_BEFORE = 'finance.approval_high_before';

    public const int DEFAULT_FREE = 25_000;

    public const int DEFAULT_MANAGER = 100_000;

    public const array FREE_CHOICES = [0, 5_000, 10_000, 25_000, 50_000, 100_000];

    public const array MANAGER_CHOICES = [25_000, 50_000, 100_000, 200_000, 500_000, 1_000_000];

    /** Les règles réglables à l'écran, par nom court. */
    public const array FIELDS = ['on' => self::ON, 'free' => self::FREE_BELOW, 'manager' => self::MANAGER_TO, 'mid_before' => self::MID_BEFORE, 'high_before' => self::HIGH_BEFORE];

    public function __construct(private Settings $settings) {}

    /**
     * La valeur posée à cet endroit, ou null si elle reprend celle du dessus.
     *
     * @return array{on: bool|null, free: int|null, manager: int|null, mid_before: bool|null, high_before: bool|null}
     */
    public function own(?int $branchId): array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $out = [];
        foreach (self::FIELDS as $field => $key) {
            $r = $this->settings->resolve($key, $branchId);
            $out[$field] = $r->source !== $at ? null : (in_array($field, ['free', 'manager'], true) ? (int) $r->value : (bool) $r->value);
        }

        /** @var array{on: bool|null, free: int|null, manager: int|null, mid_before: bool|null, high_before: bool|null} $out */
        return $out;
    }

    /**
     * Ce qui s'applique à cet endroit.
     *
     * @return array{on: bool, free: int, manager: int, mid_before: bool, high_before: bool}
     */
    public function effective(?int $branchId): array
    {
        return [
            'on' => (bool) $this->settings->get(self::ON, $branchId),
            'free' => (int) $this->settings->get(self::FREE_BELOW, $branchId),
            'manager' => (int) $this->settings->get(self::MANAGER_TO, $branchId),
            'mid_before' => (bool) $this->settings->get(self::MID_BEFORE, $branchId),
            'high_before' => (bool) $this->settings->get(self::HIGH_BEFORE, $branchId),
        ];
    }

    /** Ce que disent les règles d'une dépense de ce montant, dans cette catégorie, à cette salle. */
    public function decide(int $branchId, ?Category $category, Money $amount): ApprovalDecision
    {
        $r = $this->effective($branchId);
        $free = $r['free'];
        $manager = max($r['manager'], $free);
        $exception = $category?->approval;
        if ($exception === CategoryApproval::Free) {
            return new ApprovalDecision(null, false, 'category_free', $free, $manager);
        }
        if ($exception === CategoryApproval::DirectionBefore || $exception === CategoryApproval::DirectionAfter) {
            return new ApprovalDecision(ApprovalLevel::Direction, $exception === CategoryApproval::DirectionBefore, 'category_direction', $free, $manager);
        }
        if (! $r['on']) {
            return new ApprovalDecision(null, false, 'off', $free, $manager);
        }
        $minor = $amount->amountMinor;
        if ($minor < Money::fromDecimal((string) $free, $amount->currency)->amountMinor) {
            return new ApprovalDecision(null, false, 'below', $free, $manager);
        }
        if ($minor <= Money::fromDecimal((string) $manager, $amount->currency)->amountMinor) {
            return new ApprovalDecision(ApprovalLevel::Manager, $r['mid_before'], 'manager', $free, $manager);
        }

        return new ApprovalDecision(ApprovalLevel::Direction, $r['high_before'], 'direction', $free, $manager);
    }
}
