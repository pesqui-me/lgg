<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Support\Clients\ClientEligibility;
use App\Support\Clients\Eligibility;
use App\Support\I18n\Translate;
use App\Support\Money\Money;

/**
 * Le meilleur prix d'un client : le plus bas du prix public et des tarifs réservés auxquels il a
 * droit (sa convention, une pièce justificative à jour). Rien ne se cumule ; à égalité le prix
 * public reste. Un tarif plus bas refusé faute de pièce à jour est dit, avec la raison, pour que
 * l'accueil puisse la demander.
 */
final readonly class BestPrice
{
    /**
     * @param  list<OfferSummary>  $offers  durées en vente ici, au prix public du jour
     * @param  int|null  $personId  null = un client qui ne fait valoir ni convention ni pièce
     * @return list<PriceQuote> les durées que ce client peut acheter, chacune à son meilleur prix
     */
    public function quotes(array $offers, ?int $personId, ?string $locale = null): array
    {
        if ($offers === []) {
            return [];
        }
        $eligibility = $personId !== null && app()->bound(ClientEligibility::class)
            ? app(ClientEligibility::class)->of($personId)
            : new Eligibility;

        $durations = OfferDuration::query()
            ->whereIn('public_id', array_map(fn (OfferSummary $o): string => $o->publicId, $offers))
            ->with(['offer.rates.prices'])
            ->get()
            ->keyBy('public_id');

        $quotes = [];
        foreach ($offers as $summary) {
            // Une offre réservée à une convention n'est proposée qu'à ses membres.
            if ($summary->conventionId !== null && $summary->conventionId !== $eligibility->conventionId) {
                continue;
            }
            $duration = $durations->get($summary->publicId);
            $quotes[] = $duration instanceof OfferDuration
                ? $this->best($summary, $duration, $eligibility, $locale)
                : PriceQuote::public($summary);
        }

        return $quotes;
    }

    private function best(OfferSummary $summary, OfferDuration $duration, Eligibility $eligibility, ?string $locale): PriceQuote
    {
        $currency = $summary->price->currency->code;
        /** @var list<array{rule: string, label: string, price: Money}> $allowed */
        $allowed = [];
        /** @var list<array{label: string, price: Money, proof: string, expires: string|null}> $refused */
        $refused = [];
        $names = null;
        foreach ($duration->offer->rates as $rate) {
            $row = $rate->prices->firstWhere('offer_duration_id', $duration->id);
            if ($row === null || $row->currency !== $currency) {
                continue;
            }
            if ($rate->audience === RateAudience::Convention) {
                if ($rate->convention_id === null || $rate->convention_id !== $eligibility->conventionId) {
                    continue;
                }
            } elseif (! $eligibility->hasValidProof((string) $rate->proof_kind)) {
                $proof = $eligibility->proofs[(string) $rate->proof_kind] ?? null;
                if ($proof !== null) {
                    $names ??= $this->conventionNames();
                    $refused[] = ['label' => $this->label($rate, $names, $locale), 'price' => $row->price, 'proof' => $proof->label, 'expires' => $proof->expiresOn];
                }

                continue;
            }
            $names ??= $this->conventionNames();
            $allowed[] = ['rule' => 'rate:'.$rate->public_id, 'label' => $this->label($rate, $names, $locale), 'price' => $row->price];
        }

        $winner = null;
        $price = $summary->price;
        foreach ($allowed as $i => $candidate) {
            if ($candidate['price']->lessThan($price)) {
                $winner = $i;
                $price = $candidate['price'];
            }
        }

        $declined = [];
        foreach ($allowed as $i => $candidate) {
            if ($i !== $winner) {
                $declined[] = Translate::text('catalog::catalog.rates.declined', ['label' => $candidate['label'], 'price' => $candidate['price']->format($locale ?? app()->getLocale())], $locale);
            }
        }
        $blocked = [];
        foreach ($refused as $r) {
            if (! $r['price']->lessThan($price)) {
                continue;
            }
            $blocked[] = $this->sentence($r['expires'] === null
                ? Translate::text('catalog::catalog.rates.blocked_undated', ['label' => $r['label'], 'price' => $r['price']->format($locale ?? app()->getLocale()), 'proof' => $r['proof']], $locale)
                : Translate::text('catalog::catalog.rates.blocked_expired', ['label' => $r['label'], 'price' => $r['price']->format($locale ?? app()->getLocale()), 'proof' => $r['proof'], 'date' => OfferTerms::day($r['expires'], $locale)], $locale));
        }

        return $winner === null
            ? new PriceQuote($summary, $summary->price, PriceQuote::PUBLIC, '', $declined, $blocked)
            : new PriceQuote($summary, $price, $allowed[$winner]['rule'], $allowed[$winner]['label'], $declined, $blocked);
    }

    /** Une date abrégée (« 30 sept. ») en fin de phrase ne garde qu'un point. */
    private function sentence(string $text): string
    {
        return (string) preg_replace('/\.\.$/u', '.', $text);
    }

    /**
     * « Tarif réservé · Ministère de la Justice », « Tarif réservé · Étudiants ».
     *
     * @param  array<int, string>  $conventions
     */
    public function label(OfferRate $rate, array $conventions, ?string $locale = null): string
    {
        return Translate::text('catalog::catalog.rates.label', ['name' => $this->name($rate, $conventions, $locale)], $locale);
    }

    /**
     * @param  array<int, string>  $conventions
     */
    public function name(OfferRate $rate, array $conventions, ?string $locale = null): string
    {
        if ($rate->audience === RateAudience::Convention) {
            return $conventions[(int) $rate->convention_id] ?? Translate::text('catalog::catalog.rates.convention_ended', [], $locale);
        }
        $name = trim($rate->name->in($locale));
        if ($name !== '') {
            return $name;
        }

        return app()->bound(ClientEligibility::class)
            ? (app(ClientEligibility::class)->proofKinds()[(string) $rate->proof_kind] ?? (string) $rate->proof_kind)
            : (string) $rate->proof_kind;
    }

    /**
     * @return array<int, string>
     */
    public function conventionNames(): array
    {
        if (! app()->bound(ClientEligibility::class)) {
            return [];
        }

        return array_map(fn (array $c): string => $c['name'], app(ClientEligibility::class)->conventions());
    }
}
