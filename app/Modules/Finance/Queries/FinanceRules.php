<?php

declare(strict_types=1);

namespace App\Modules\Finance\Queries;

use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Enums\SettingScope;

/**
 * Les règles de la trésorerie réglables par salle (Réglages › Trésorerie › Règles), chacune avec sa
 * valeur pour toutes les salles et, au besoin, celle d'une salle.
 */
final readonly class FinanceRules
{
    /** L'argent remis à la fermeture va directement au coffre de la salle, plutôt qu'« en main ». */
    public const string CASH_TO_SAFE = 'finance.cash_to_safe';

    /** Après combien de jours l'argent gardé en main prévient la direction (0 : jamais). */
    public const string HELD_DAYS = 'finance.held_alert_days';

    public const int DEFAULT_HELD_DAYS = 2;

    /** Les choix proposés pour le rappel, en jours. */
    public const array HELD_CHOICES = [0, 1, 2, 3, 7];

    /** Au-delà de ce montant, un justificatif est demandé (jamais exigé) ; 0 : jamais demandé. */
    public const string RECEIPT_FROM = 'finance.receipt_from';

    public const int DEFAULT_RECEIPT_FROM = 10_000;

    /** Les seuils proposés pour le justificatif, en unités de la monnaie. */
    public const array RECEIPT_CHOICES = [0, 5_000, 10_000, 25_000, 50_000];

    /** Combien de jours avant l'échéance d'une dépense qui revient on prévient (0 : le jour même). */
    public const string BILL_DAYS = 'finance.bill_remind_days';

    public const int DEFAULT_BILL_DAYS = 3;

    public const array BILL_CHOICES = [0, 1, 3, 5, 7];

    /** À quel pourcentage d'un budget on prévient, avant le dépassement (0 : seulement au dépassement). */
    public const string BUDGET_WARN = 'finance.budget_warn_at';

    public const int DEFAULT_BUDGET_WARN = 80;

    public const array BUDGET_CHOICES = [0, 70, 80, 90];

    /** Une dépense se date jusqu'à 31 jours en arrière ; au-delà, la direction. */
    public const int BACKDATE_DAYS = 31;

    /** Les règles réglables à l'écran, par nom court. */
    public const array FIELDS = ['to_safe' => self::CASH_TO_SAFE, 'held' => self::HELD_DAYS, 'receipt' => self::RECEIPT_FROM, 'bill' => self::BILL_DAYS, 'budget' => self::BUDGET_WARN];

    public function __construct(private Settings $settings) {}

    /**
     * La valeur posée à cet endroit (toutes les salles : null ; une salle : son id), ou null si
     * elle reprend celle du dessus.
     *
     * @return array{to_safe: bool|null, held: int|null, receipt: int|null, bill: int|null, budget: int|null}
     */
    public function own(?int $branchId): array
    {
        $at = $branchId === null ? SettingScope::Organization : SettingScope::Branch;
        $safe = $this->settings->resolve(self::CASH_TO_SAFE, $branchId);
        $held = $this->settings->resolve(self::HELD_DAYS, $branchId);
        $receipt = $this->settings->resolve(self::RECEIPT_FROM, $branchId);
        $bill = $this->settings->resolve(self::BILL_DAYS, $branchId);
        $budget = $this->settings->resolve(self::BUDGET_WARN, $branchId);

        return [
            'to_safe' => $safe->source === $at ? (bool) $safe->value : null,
            'held' => $held->source === $at ? (int) $held->value : null,
            'receipt' => $receipt->source === $at ? (int) $receipt->value : null,
            'bill' => $bill->source === $at ? (int) $bill->value : null,
            'budget' => $budget->source === $at ? (int) $budget->value : null,
        ];
    }

    /**
     * Ce qui s'applique à cet endroit.
     *
     * @return array{to_safe: bool, held: int, receipt: int, bill: int, budget: int}
     */
    public function effective(?int $branchId): array
    {
        return [
            'to_safe' => (bool) $this->settings->get(self::CASH_TO_SAFE, $branchId),
            'held' => (int) $this->settings->get(self::HELD_DAYS, $branchId),
            'receipt' => $this->receiptFrom($branchId),
            'bill' => $this->billDays($branchId),
            'budget' => $this->budgetWarn($branchId),
        ];
    }

    /** Le montant (en unités de la monnaie) au-delà duquel un justificatif est demandé ; 0 : jamais. */
    public function receiptFrom(?int $branchId): int
    {
        return (int) $this->settings->get(self::RECEIPT_FROM, $branchId);
    }

    public function cashToSafe(int $branchId): bool
    {
        return (bool) $this->settings->get(self::CASH_TO_SAFE, $branchId);
    }

    public function heldDays(int $branchId): int
    {
        return (int) $this->settings->get(self::HELD_DAYS, $branchId);
    }

    public function billDays(?int $branchId): int
    {
        return (int) $this->settings->get(self::BILL_DAYS, $branchId);
    }

    public function budgetWarn(?int $branchId): int
    {
        return (int) $this->settings->get(self::BUDGET_WARN, $branchId);
    }
}
