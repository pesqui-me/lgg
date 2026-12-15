<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Queries;

use App\Modules\Catalog\Actions\GenerateOfferCodes;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Livewire\OfferWizard;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Presenters\OfferTerms;
use App\Modules\Organization\Contracts\Settings;
use App\Support\I18n\Translate;
use App\Support\Money\Currency;
use App\Support\Money\Money;
use InvalidArgumentException;

/**
 * Ce que l'assistant affiche autour de la saisie : familles, modèles à reprendre, colonnes de
 * prix, codes générés, équivalent par mois et aperçu de l'offre à la caisse et sur le site.
 */
final readonly class WizardPreview
{
    public function __construct(
        private GenerateOfferCodes $codes,
        private Settings $settings,
    ) {}

    /**
     * @param  list<array{key: string, id: string, on: bool, preset: bool, value: string, unit: string, sessions: string, prices: array<string, string>}>  $rows
     * @param  list<int>  $branches
     * @param  array<int, string>  $branchNames
     * @return array<string, mixed>
     */
    public function handle(?string $offerId, string $kindValue, string $name, array $rows, bool $samePrice, array $branches, string $validity, string $trialLength, string $description, array $branchNames): array
    {
        $locale = app()->getLocale();
        $currency = Currency::of((string) $this->settings->get('organization.currency'));
        $kind = OfferKind::tryFrom($kindValue);
        $offer = $offerId !== null ? Offer::query()->with('durations')->where('public_id', $offerId)->first() : null;
        $locked = $offer?->isLocked() ?? false;

        $columns = [];
        if (! $samePrice && count($branchNames) > 1) {
            foreach ($branches as $id) {
                if (isset($branchNames[$id])) {
                    $columns[] = ['key' => 'b'.$id, 'label' => $branchNames[$id]];
                }
            }
        }
        if ($columns === []) {
            $columns[] = ['key' => 'all', 'label' => ''];
        }
        $first = $columns[0]['key'];

        [$validityValue, $validityUnit] = OfferWizard::length($validity);
        [$trialValue, $trialUnit] = OfferWizard::length($trialLength);

        // Codes : ceux des durées déjà vendues restent ; les autres suivent le nom.
        $existingCodes = [];
        foreach ($offer->durations ?? [] as $duration) {
            $existingCodes[$duration->public_id] = $duration->code;
        }
        $lengths = [];
        foreach ($rows as $i => $row) {
            $lengths[$i] = $this->lengthOf($kind, $row, $validityValue, $validityUnit, $trialValue, $trialUnit);
        }
        $on = array_filter($lengths, fn (int $i): bool => $rows[$i]['on'], ARRAY_FILTER_USE_KEY);
        $generated = ['base' => '', 'durations' => []];
        if ($kind !== null && trim($name) !== '' && ! $locked) {
            $generated = $this->codes->handle($name, $kind, array_values($on), $offer?->id);
        }
        $generatedByRow = array_combine(array_keys($on), $generated['durations'] === [] ? array_fill(0, count($on), '') : $generated['durations']);

        $oneMonth = null;
        foreach ($rows as $i => $row) {
            if ($row['on'] && $kind === OfferKind::Membership && OfferTerms::months($lengths[$i]['value'], $lengths[$i]['unit']) === 1) {
                $oneMonth = $this->money($row['prices'][$first] ?? '', $currency);
            }
        }

        $view = [];
        $tiles = [];
        foreach ($rows as $i => $row) {
            $length = $lengths[$i];
            $code = match (true) {
                ! $row['on'] => '',
                $row['id'] !== '' && isset($existingCodes[$row['id']]) && $locked => $existingCodes[$row['id']],
                $locked && $kind !== null => $this->codes->forDuration($offer->code, $kind, $length['value'], $length['unit'], $length['sessions'], $offer->id),
                default => $generatedByRow[$i] ?? '',
            };
            $label = $kind !== null ? self::rowLabel($kind, $length['value'], $length['unit'], $length['sessions']) : '';
            $price = $this->money($row['prices'][$first] ?? '', $currency);
            $view[$i] = [
                'label' => $label,
                'code' => $code,
                'lockedLength' => $locked && $row['id'] !== '',
                'per' => $row['on'] && $kind !== null ? $this->per($kind, $length, $price, $oneMonth, $locale) : '',
                'months' => $kind === OfferKind::Membership ? (OfferTerms::months($length['value'], $length['unit']) ?? 0) : 0,
                'sessions' => $kind === OfferKind::Pass ? (int) $length['sessions'] : 0,
            ];
            if ($row['on'] && $kind !== null) {
                $tiles[] = ['label' => $label, 'price' => $price?->format($locale)];
            }
        }

        $models = Offer::query()->orderBy('sort_order')->orderBy('code')->limit(8)->get()
            ->map(fn (Offer $model): array => ['publicId' => $model->public_id, 'name' => $model->name->in($locale), 'icon' => $model->kind->icon()])
            ->all();

        $fromPrice = null;
        foreach ($tiles as $tile) {
            $fromPrice ??= $tile['price'];
        }

        return [
            'kindEnum' => $kind,
            'families' => array_map(fn (OfferKind $family): array => [
                'value' => $family->value,
                'icon' => $family->icon(),
                'label' => OfferTerms::kind($family, $locale),
                'text' => Translate::text('catalog::catalog.wizard.family_text.'.$family->value, [], $locale),
                'example' => Translate::text('catalog::catalog.wizard.family_example.'.$family->value, [], $locale),
            ], OfferKind::cases()),
            'models' => array_values($models),
            'branchNames' => $branchNames,
            'columns' => $columns,
            'rowsView' => $view,
            'codeBase' => $locked ? $offer->code : $generated['base'],
            'locked' => $locked,
            'editing' => $offer !== null,
            'draft' => $offer?->isDraft() ?? false,
            'money' => [
                'locale' => $locale,
                'currency' => $currency->code,
                'digits' => $currency->minorDigits,
                'symbol' => trim((string) preg_replace('/[\d\s\x{00a0}\x{202f},.]+/u', ' ', Money::of(0, $currency)->format($locale))),
                'perMonth' => Translate::text('catalog::catalog.list.per_month', [], $locale),
                'perSession' => Translate::text('catalog::catalog.list.per_session', [], $locale),
            ],
            'validities' => $this->options(OfferWizard::VALIDITIES, $locale),
            'trialLengths' => $this->options(OfferWizard::TRIAL_LENGTHS, $locale),
            'preview' => [
                'name' => trim($name),
                'description' => trim($description),
                'tiles' => $tiles,
                'from' => $fromPrice,
            ],
        ];
    }

    /** « 3 mois », « 10 séances », ou « La séance » pour une séance unique. */
    public static function rowLabel(OfferKind $kind, ?int $value, ?DurationUnit $unit, ?int $sessions): string
    {
        $label = OfferTerms::durationLabel($kind, $value, $unit, $sessions);

        return $label !== '' ? $label : Translate::text('catalog::catalog.list.single_row');
    }

    /**
     * @param  array{value: string, unit: string, sessions: string}  $row
     * @return array{value: int|null, unit: DurationUnit|null, sessions: int|null}
     */
    private function lengthOf(?OfferKind $kind, array $row, ?int $validityValue, ?DurationUnit $validityUnit, ?int $trialValue, ?DurationUnit $trialUnit): array
    {
        $int = fn (string $v): ?int => ctype_digit(trim($v)) && (int) $v > 0 ? (int) $v : null;

        return match ($kind) {
            OfferKind::Membership => ['value' => $int($row['value']), 'unit' => DurationUnit::tryFrom($row['unit']), 'sessions' => null],
            OfferKind::Pass => ['value' => $validityValue, 'unit' => $validityUnit, 'sessions' => $int($row['sessions'])],
            OfferKind::Trial => ['value' => $trialValue, 'unit' => $trialUnit, 'sessions' => null],
            default => ['value' => null, 'unit' => null, 'sessions' => null],
        };
    }

    /**
     * @param  array{value: int|null, unit: DurationUnit|null, sessions: int|null}  $length
     */
    private function per(OfferKind $kind, array $length, ?Money $price, ?Money $oneMonth, string $locale): string
    {
        if ($price === null) {
            return '';
        }
        $months = OfferTerms::months($length['value'], $length['unit']);
        if ($kind === OfferKind::Membership && $months !== null && $months > 1) {
            $monthly = OfferTerms::perMonth($price, $months);
            $saving = $oneMonth !== null ? OfferTerms::saving($monthly, $oneMonth) : 0;

            return Translate::text('catalog::catalog.list.per_month', ['amount' => $monthly->format($locale)], $locale)
                .($saving > 0 ? ' · −'.$saving.' %' : '');
        }
        if ($kind === OfferKind::Pass && $length['sessions'] !== null && $length['sessions'] > 1) {
            $each = Money::of(intdiv(2 * $price->amountMinor + $length['sessions'], 2 * $length['sessions']), $price->currency);

            return Translate::text('catalog::catalog.list.per_session', ['amount' => $each->format($locale)], $locale);
        }

        return '';
    }

    private function money(string $amount, Currency $currency): ?Money
    {
        if (trim($amount) === '') {
            return null;
        }
        try {
            $money = Money::fromDecimal($amount, $currency);
        } catch (InvalidArgumentException) {
            return null;
        }

        return $money->isNegative() ? null : $money;
    }

    /**
     * @param  list<string>  $values
     * @return array<string, string>
     */
    private function options(array $values, string $locale): array
    {
        $options = [];
        foreach ($values as $value) {
            [$count, $unit] = OfferWizard::length($value);
            $options[$value] = $count !== null && $unit !== null
                ? trans_choice('catalog::catalog.units.'.$unit->value, $count, ['count' => $count], $locale)
                : $value;
        }

        return $options;
    }
}
