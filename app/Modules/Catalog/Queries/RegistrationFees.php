<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Data\RegistrationFee;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * Les frais d'inscription de chaque succursale : un réglage de la direction, désactivé au départ.
 * Ils se paient une fois, par un nouveau client (jamais eu d'abonnement ni de carnet), à l'achat
 * d'un abonnement ou d'un carnet. Une découverte ou une séance seule n'en paie pas.
 */
final readonly class RegistrationFees
{
    public const string ON = 'catalog.registration_fee_on';

    public const string AMOUNT = 'catalog.registration_fee';

    /** Plafond de saisie, en unités mineures. */
    public const int MAX = 100_000_000;

    public function __construct(
        private Settings $settings,
        private Branches $branches,
    ) {}

    /** Le montant demandé à un nouveau client dans cette succursale, ou null si elle n'en demande pas. */
    public function forBranch(int $branchId): ?Money
    {
        if ($this->settings->get(self::ON, $branchId) !== true) {
            return null;
        }
        $amount = (int) $this->settings->get(self::AMOUNT, $branchId);

        return $amount > 0 ? Money::of($amount, $this->currency()) : null;
    }

    /** Le montant enregistré, même désactivé (pour le proposer à nouveau quand on les réactive). */
    public function savedAmount(int $branchId): ?Money
    {
        $amount = (int) $this->settings->get(self::AMOUNT, $branchId);

        return $amount > 0 ? Money::of($amount, $this->currency()) : null;
    }

    /**
     * Les frais de chaque succursale active (null = aucun).
     *
     * @return array<int, Money|null>
     */
    public function byBranch(): array
    {
        $out = [];
        foreach ($this->branches->activeIds() as $branchId) {
            $out[$branchId] = $this->forBranch($branchId);
        }

        return $out;
    }

    /** Une succursale au moins en demande. */
    public function anyOn(): bool
    {
        return array_filter($this->byBranch()) !== [];
    }

    /**
     * Les frais d'une vente à un nouveau client, ou null : succursale sans frais, ou aucune ligne
     * n'est un abonnement ni un carnet. Offerts si une promotion retenue sur une ligne les offre.
     *
     * @param  list<PriceQuote>  $quotes
     */
    public function quote(int $branchId, array $quotes, ?string $locale = null): ?RegistrationFee
    {
        $applies = false;
        foreach ($quotes as $quote) {
            $applies = $applies || in_array($quote->offer->kind, [OfferKind::Membership, OfferKind::Pass], true);
        }
        $amount = $applies ? $this->forBranch($branchId) : null;
        if ($amount === null) {
            return null;
        }

        $locale ??= app()->getLocale();
        $ids = array_values(array_unique(array_filter(array_map(fn (PriceQuote $q): ?string => $q->promotion, $quotes))));
        $promotion = $ids === [] ? null : OfferPromotion::query()
            ->whereIn('public_id', $ids)
            ->where('waives_fee', true)
            ->orderBy('id')
            ->first();

        return new RegistrationFee(
            $amount,
            Translate::text('catalog::catalog.fee.label', [], $locale),
            $promotion?->public_id,
            $promotion !== null ? Translate::text('catalog::catalog.fee.offered_by', ['name' => $promotion->name->in($locale)], $locale) : '',
            $promotion?->name->in($locale) ?? '',
        );
    }

    private function currency(): string
    {
        return (string) $this->settings->get('organization.currency');
    }
}
