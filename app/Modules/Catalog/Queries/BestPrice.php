<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Data\PriceQuote;
use App\Modules\Catalog\Enums\PromotionAudience;
use App\Modules\Catalog\Enums\RateAudience;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Catalog\Models\OfferPromotion;
use App\Modules\Catalog\Models\OfferRate;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Catalog\Presenters\PromotionTerms;
use App\Support\Clients\ClientEligibility;
use App\Support\Clients\Eligibility;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Le meilleur prix d'un client : le plus bas du prix public, des promotions en cours et des tarifs
 * réservés auxquels il a droit (sa convention, une pièce justificative à jour). Rien ne se cumule,
 * on compare les prix finaux ; à égalité le prix public reste, puis le tarif réservé. Un prix plus
 * bas qui ne s'applique pas à lui (pièce périmée, promotion pour les nouveaux clients, places
 * prises) est dit, avec la raison, pour que l'accueil n'ait rien à deviner.
 */
final readonly class BestPrice
{
    /** Vente au comptoir. */
    public const string DESK = 'desk';

    /** Commande sur le site, sans fiche client. */
    public const string SITE = 'site';

    public function __construct(private BranchToday $today) {}

    /**
     * @param  list<OfferSummary>  $offers  durées en vente ici, au prix public du jour
     * @param  int|null  $personId  null = un client qui ne fait valoir ni convention ni pièce
     * @param  string|null  $code  code promo donné par le client
     * @param  bool  $returning  sur le site : ce contact est déjà client, pas de promotion « nouveaux clients »
     * @return list<PriceQuote> les durées que ce client peut acheter, chacune à son meilleur prix
     */
    public function quotes(array $offers, ?int $personId, ?string $locale = null, string $channel = self::DESK, ?string $code = null, bool $returning = false): array
    {
        if ($offers === []) {
            return [];
        }
        $eligibility = $personId !== null && app()->bound(ClientEligibility::class)
            ? app(ClientEligibility::class)->of($personId)
            : new Eligibility;
        $context = new PromotionContext($personId, $channel, self::normalizeCode($code), $this->today->days(), $returning ? false : null);

        $durations = OfferDuration::query()
            ->whereIn('public_id', array_map(fn (OfferSummary $o): string => $o->publicId, $offers))
            ->with(['offer.rates.prices'])
            ->get()
            ->keyBy('public_id');
        $promotions = $this->running(array_values(array_map(fn (OfferDuration $d): int => $d->id, $durations->all())), $context);

        $quotes = [];
        foreach ($offers as $summary) {
            // Une offre réservée à une convention n'est proposée qu'à ses membres.
            if ($summary->conventionId !== null && $summary->conventionId !== $eligibility->conventionId) {
                continue;
            }
            $duration = $durations->get($summary->publicId);
            $quotes[] = $duration instanceof OfferDuration
                ? $this->best($summary, $duration, $eligibility, $promotions, $context, $locale)
                : PriceQuote::public($summary);
        }

        return $quotes;
    }

    /**
     * @param  Collection<int, OfferPromotion>  $promotions
     */
    private function best(OfferSummary $summary, OfferDuration $duration, Eligibility $eligibility, Collection $promotions, PromotionContext $context, ?string $locale): PriceQuote
    {
        $currency = $summary->price->currency->code;
        /** @var list<array{rule: string, label: string, price: Money, promotion?: string, until?: string, newOnly?: bool}> $allowed */
        $allowed = [];
        /** @var list<array{label: string, price: Money, why: string, max: int|null}> $missed */
        $missed = [];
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

        $day = $context->days[$summary->branchId] ?? $this->today->day($summary->branchId);
        foreach ($promotions as $promotion) {
            if (! $this->covers($promotion, $duration->id, $summary->branchId, $day)) {
                continue;
            }
            // Un code promo ne se devine pas : sans le bon code, la promotion n'existe pas.
            if ($promotion->code !== null && $promotion->code !== $context->code) {
                continue;
            }
            $new = $promotion->apply($summary->price);
            if ($new === null) {
                continue;
            }
            $label = PromotionTerms::label($promotion, $locale);
            if ($promotion->max_uses !== null && (int) $promotion->uses_count >= $promotion->max_uses) {
                $missed[] = ['label' => $label, 'price' => $new, 'why' => 'full', 'max' => $promotion->max_uses];

                continue;
            }
            $newOnly = $promotion->audience === PromotionAudience::NewClients;
            if ($newOnly) {
                // Sans fiche, au comptoir, on ne sait pas : on choisit d'abord le client. Sur le site,
                // la personne se dit nouvelle : la commande le vérifie, puis l'accueil à l'activation.
                if ($context->personId === null && $context->channel !== self::SITE) {
                    continue;
                }
                if (($context->personId !== null || $context->known !== null) && ! $context->isNewClient()) {
                    $missed[] = ['label' => $label, 'price' => $new, 'why' => 'new', 'max' => null];

                    continue;
                }
            }
            $allowed[] = ['rule' => 'promo:'.$promotion->public_id, 'label' => $label, 'price' => $new, 'promotion' => $promotion->public_id, 'until' => $promotion->ends_on->toDateString(), 'newOnly' => $newOnly];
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
        foreach ($missed as $m) {
            if ($m['price']->lessThan($price)) {
                $declined[] = $this->sentence(Translate::text('catalog::catalog.promotions.missed_'.$m['why'], ['label' => $m['label'], 'price' => $m['price']->format($locale ?? app()->getLocale()), 'max' => (int) $m['max']], $locale));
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

        if ($winner === null) {
            return new PriceQuote($summary, $summary->price, PriceQuote::PUBLIC, '', $declined, $blocked);
        }
        $won = $allowed[$winner];

        return new PriceQuote($summary, $price, $won['rule'], $won['label'], $declined, $blocked, $won['promotion'] ?? null, $won['until'] ?? null, $won['newOnly'] ?? false);
    }

    /**
     * Les promotions qui peuvent s'appliquer aujourd'hui dans au moins une succursale, avec leurs
     * places prises.
     *
     * @param  list<int>  $durationIds
     * @return Collection<int, OfferPromotion>
     */
    public function running(array $durationIds, PromotionContext $context): Collection
    {
        if ($durationIds === [] || $context->days === []) {
            return new Collection;
        }

        return OfferPromotion::query()
            ->whereNull('stopped_at')
            ->whereDate('starts_on', '<=', max($context->days))
            ->whereDate('ends_on', '>=', min($context->days))
            ->where($context->channel === self::SITE ? 'on_site' : 'at_desk', true)
            ->whereHas('durations', fn (Builder $q) => $q->whereIn('offer_durations.id', $durationIds))
            ->with(['durations:id', 'branches'])
            ->withCount('uses')
            ->orderBy('id')
            ->get()
            ->toBase();
    }

    /** La promotion vise cette durée, dans cette succursale, ce jour-là. */
    public function covers(OfferPromotion $promotion, int $durationId, int $branchId, string $day): bool
    {
        return $promotion->starts_on->toDateString() <= $day
            && $promotion->ends_on->toDateString() >= $day
            && $promotion->durations->contains('id', $durationId)
            && in_array($branchId, $promotion->branchIds(), true);
    }

    public static function normalizeCode(?string $code): ?string
    {
        $code = mb_strtoupper(trim((string) $code));

        return $code === '' ? null : $code;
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
