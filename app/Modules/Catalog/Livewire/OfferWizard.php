<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\UpdateOffer;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Enums\OfferStatus;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Queries\BestPrice;
use App\Modules\Catalog\Queries\WizardPreview;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\ClientEligibility;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Créer ou modifier une offre en trois étapes : la famille, le nom et les prix par durée, puis
 * les règles et l'accroche. Le code se lit pendant la saisie du nom ; l'aperçu montre l'offre
 * telle que l'accueil et le site la verront. Réservé à la direction.
 */
#[Layout('layouts::admin')]
final class OfferWizard extends Component
{
    /** Durées proposées d'office : abonnement en mois, carnet en séances. */
    private const array PRESETS = [
        'membership' => [[1, true], [3, true], [6, false], [12, false]],
        'pass' => [[5, false], [10, true], [20, false]],
    ];

    public const array VALIDITIES = ['1-month', '2-month', '3-month', '6-month', '1-year'];

    public const array TRIAL_LENGTHS = ['1-day', '3-day', '1-week', '2-week', '1-month'];

    /** Offre modifiée (identifiant public) ; null pour une création. */
    public ?string $offerId = null;

    public int $step = 1;

    public string $kind = '';

    public string $name = '';

    /**
     * @var list<array{key: string, id: string, on: bool, preset: bool, value: string, unit: string, sessions: string, prices: array<string, string>}>
     */
    public array $rows = [];

    public bool $samePrice = true;

    /** Validité d'un carnet, ex. « 2-month ». */
    public string $validity = '2-month';

    /** Durée d'une découverte, ex. « 1-week ». */
    public string $trialLength = '1-week';

    /** @var list<int> Succursales où l'offre est vendue. */
    public array $branches = [];

    public bool $allBranchesAccess = false;

    public bool $allowPause = true;

    public bool $isPublic = true;

    /** Réservée aux membres de cette convention ; vide = tout le monde. */
    public string $conventionId = '';

    public string $description = '';

    /** @var list<string> Points forts dans la langue principale (trois cases ; la vitrine en gère plus). */
    public array $highlights = ['', '', ''];

    public string $error = '';

    /** @var array{status: string, name: string, publicId: string, codes: list<array{label: string, code: string}>, reserved: string}|null */
    public ?array $done = null;

    public function mount(Branches $branches, ?string $offer = null): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->branches = $branches->activeIds();

        if ($offer !== null) {
            $model = Offer::query()->where('public_id', $offer)->firstOrFail();
            $this->offerId = $model->public_id;
            $this->load($model, $branches, true);
            // « Modifier » depuis l'onglet Règles de la fiche ouvre directement la 3ᵉ étape.
            $this->step = request()->query('etape') === '3' ? 3 : 2;

            return;
        }

        // « Dupliquer » depuis la fiche d'une offre.
        $from = request()->query('depuis');
        if (is_string($from) && $from !== '') {
            $this->copyFrom($from, $branches);
        }
    }

    public function chooseKind(string $kind): void
    {
        $family = OfferKind::tryFrom($kind);
        if ($family === null || $this->offerId !== null) {
            return;
        }
        if ($family->value !== $this->kind) {
            $this->kind = $family->value;
            $this->rows = $this->presets($family);
            $this->allowPause = true;
            $this->isPublic = true;
            $this->conventionId = '';
        }
        $this->error = '';
        $this->step = 2;
    }

    /** « Une convention seulement » : la première convention en cours, à changer dans la liste. */
    public function reserve(): void
    {
        if ($this->conventionId === '' && $this->kind !== OfferKind::Trial->value && app()->bound(ClientEligibility::class)) {
            $this->conventionId = (string) (array_key_first(app(ClientEligibility::class)->conventions()) ?? '');
        }
    }

    /** Partir d'une offre existante : tout est repris sauf le nom (et donc le code). */
    public function copyFrom(string $publicId, Branches $branches): void
    {
        $model = Offer::query()->where('public_id', $publicId)->first();
        if ($model === null || $this->offerId !== null) {
            return;
        }
        $this->load($model, $branches, false);
        $this->name = '';
        $this->error = '';
        $this->step = 2;
    }

    public function next(): void
    {
        $this->error = '';
        if ($this->step === 2) {
            $problem = $this->checkNameAndPrices();
            if ($problem !== null) {
                $this->error = $problem;

                return;
            }
        }
        $this->step = min(3, $this->step + 1);
    }

    public function back(): void
    {
        $this->error = '';
        $first = $this->offerId === null ? 1 : 2;
        $this->step = max($first, $this->step - 1);
    }

    public function goTo(int $step): void
    {
        if ($step < $this->step && $step >= ($this->offerId === null ? 1 : 2)) {
            $this->error = '';
            $this->step = $step;
        }
    }

    public function addRow(): void
    {
        $kind = OfferKind::tryFrom($this->kind);
        if ($kind === null || ! $kind->hasSeveralDurations() || count($this->rows) >= 8) {
            return;
        }
        $this->rows[] = $this->row(uniqid('r'), '', true, false, '', 'month', '');
    }

    public function removeRow(int $index): void
    {
        if (isset($this->rows[$index]) && ! $this->rows[$index]['preset'] && $this->rows[$index]['id'] === '') {
            $rows = $this->rows;
            unset($rows[$index]);
            $this->rows = array_values($rows);
        }
    }

    /**
     * Un même prix partout, ou un prix par succursale : en séparant, chaque succursale part du
     * prix commun ; en réunissant, le prix de la première succursale devient le prix commun.
     */
    public function toggleSamePrice(): void
    {
        $this->samePrice = ! $this->samePrice;
        foreach ($this->rows as $i => $row) {
            if (! $this->samePrice) {
                foreach ($this->branches as $branchId) {
                    if (($row['prices']['b'.$branchId] ?? '') === '') {
                        $this->rows[$i]['prices']['b'.$branchId] = $row['prices']['all'] ?? '';
                    }
                }
            } elseif (($row['prices']['all'] ?? '') === '') {
                foreach ($this->branches as $branchId) {
                    if (($row['prices']['b'.$branchId] ?? '') !== '') {
                        $this->rows[$i]['prices']['all'] = $row['prices']['b'.$branchId];
                        break;
                    }
                }
            }
        }
    }

    public function toggleBranch(int $branchId, Branches $branches): void
    {
        if (! in_array($branchId, $branches->activeIds(), true)) {
            return;
        }
        if (in_array($branchId, $this->branches, true)) {
            if (count($this->branches) > 1) {
                $this->branches = array_values(array_diff($this->branches, [$branchId]));
            }
        } else {
            $this->branches[] = $branchId;
            sort($this->branches);
        }
    }

    /**
     * Enregistre : « sale » met en vente, « draft » garde en brouillon, « keep » garde l'état
     * actuel de l'offre modifiée.
     */
    public function save(string $as, CreateOffer $create, UpdateOffer $update, Branches $branches): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->error = '';
        $problem = $this->checkNameAndPrices();
        if ($problem !== null) {
            $this->error = $problem;
            $this->step = 2;

            return;
        }

        $existing = $this->offerId !== null ? Offer::query()->where('public_id', $this->offerId)->firstOrFail() : null;
        $status = match ($as) {
            'draft' => OfferStatus::Draft,
            'keep' => $existing->status ?? OfferStatus::OnSale,
            default => OfferStatus::OnSale,
        };

        $input = new OfferInput(
            [(string) config('app.locale') => $this->name] + ($existing !== null ? $existing->name->values : []),
            OfferKind::from($this->kind),
            $this->durationInputs($branches->activeIds()),
            [(string) config('app.locale') => $this->description] + ($existing !== null ? $existing->description->values : []),
            $this->allBranchesAccess,
            $this->allowPause,
            $this->isPublic,
            $status,
            ctype_digit($this->conventionId) ? (int) $this->conventionId : null,
            [(string) config('app.locale') => $this->highlights] + ($existing !== null ? $existing->highlights->values : []),
        );

        try {
            $offer = $existing !== null
                ? $update->handle($existing, $input, $this->actorId())
                : $create->handle($input, $this->actorId());
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();
            $this->step = in_array($e->field, ['description', 'highlights', 'convention'], true) ? 3 : 2;

            return;
        }

        $offer->load('durations');
        $codes = [];
        foreach ($offer->durations as $duration) {
            $codes[] = [
                'label' => WizardPreview::rowLabel($offer->kind, $duration->duration_value, $duration->duration_unit, $duration->sessions),
                'code' => $duration->code,
            ];
        }

        if ($existing !== null) {
            session()->flash('catalog.notice', Translate::text('catalog::catalog.wizard.saved', ['name' => $offer->name->in()]));
            $this->redirect(route('catalog.offers.show', $offer->public_id), navigate: true);

            return;
        }

        $this->done = [
            'status' => $offer->status->value,
            'name' => $offer->name->in(),
            'publicId' => $offer->public_id,
            'codes' => $codes,
            'reserved' => $offer->convention_id !== null ? (app(BestPrice::class)->conventionNames()[$offer->convention_id] ?? '') : '',
        ];
        $this->step = 4;
    }

    /** Une autre offre, depuis le début. */
    public function again(Branches $branches): void
    {
        $this->reset();
        $this->branches = $branches->activeIds();
    }

    public function render(WizardPreview $preview, Branches $branches): View
    {
        $title = $this->offerId === null
            ? Translate::text('catalog::catalog.wizard.title_new')
            : Translate::text('catalog::catalog.wizard.title_edit', ['name' => $this->name]);

        return view('catalog::livewire.offer-wizard', [
            ...$preview->handle($this->offerId, $this->kind, $this->name, $this->rows, $this->samePrice, $this->branches, $this->validity, $this->trialLength, $this->description, $branches->names()),
            'title' => $title,
            // Les conventions en cours, pour réserver l'offre à leurs membres.
            'conventions' => app()->bound(ClientEligibility::class) ? app(ClientEligibility::class)->conventions() : [],
        ])->title($title);
    }

    /**
     * Les lignes cochées, avec leurs prix par succursale : vide là où l'offre n'est pas vendue.
     *
     * @param  list<int>  $activeIds
     * @return list<DurationInput>
     */
    private function durationInputs(array $activeIds): array
    {
        $kind = OfferKind::from($this->kind);
        [$validityValue, $validityUnit] = self::length($this->validity);
        [$trialValue, $trialUnit] = self::length($this->trialLength);

        $inputs = [];
        foreach ($this->rows as $row) {
            if (! $row['on']) {
                continue;
            }
            $prices = [];
            foreach ($activeIds as $branchId) {
                $prices[$branchId] = in_array($branchId, $this->branches, true)
                    ? ($this->samePrice ? ($row['prices']['all'] ?? '') : ($row['prices']['b'.$branchId] ?? ''))
                    : '';
            }
            $inputs[] = new DurationInput(
                match ($kind) {
                    OfferKind::Membership => self::int($row['value']),
                    OfferKind::Pass => $validityValue,
                    OfferKind::Trial => $trialValue,
                    OfferKind::Single => null,
                },
                match ($kind) {
                    OfferKind::Membership => DurationUnit::tryFrom($row['unit']),
                    OfferKind::Pass => $validityUnit,
                    OfferKind::Trial => $trialUnit,
                    OfferKind::Single => null,
                },
                $kind === OfferKind::Pass ? self::int($row['sessions']) : null,
                $prices,
                $row['id'] !== '' ? $row['id'] : null,
            );
        }

        return $inputs;
    }

    /** Ce qui manque à l'étape 2, en clair, ou null. */
    private function checkNameAndPrices(): ?string
    {
        if (OfferKind::tryFrom($this->kind) === null) {
            return Translate::text('catalog::catalog.errors.kind_required');
        }
        if (trim($this->name) === '') {
            return Translate::text('catalog::catalog.errors.name_required');
        }
        $on = array_filter($this->rows, fn (array $row): bool => $row['on']);
        if ($on === []) {
            return Translate::text('catalog::catalog.errors.durations_required');
        }
        foreach ($on as $row) {
            if ($this->kind === OfferKind::Membership->value && (self::int($row['value']) === null || DurationUnit::tryFrom($row['unit']) === null)) {
                return Translate::text('catalog::catalog.errors.duration_required');
            }
            if ($this->kind === OfferKind::Pass->value && self::int($row['sessions']) === null) {
                return Translate::text('catalog::catalog.errors.sessions_required');
            }
        }

        return null;
    }

    private function load(Offer $model, Branches $branches, bool $keepIds): void
    {
        $model->load(['durations', 'prices' => fn ($q) => $q->withoutGlobalScope('branch')]);
        $locale = (string) config('app.locale');
        $this->kind = $model->kind->value;
        $this->name = $model->name->values[$locale] ?? $model->name->in($locale);
        $this->description = $model->description->values[$locale] ?? $model->description->in($locale);
        $lines = $model->highlights->values[$locale] ?? [];
        $this->highlights = array_pad($lines, max(3, count($lines)), '');
        $this->allBranchesAccess = $model->all_branches_access;
        $this->allowPause = $model->allow_pause;
        $this->isPublic = $model->is_public;
        $this->conventionId = $model->convention_id !== null ? (string) $model->convention_id : '';

        $active = $branches->activeIds();
        $sold = [];
        $rows = [];
        $sameEverywhere = true;
        foreach ($model->durations as $duration) {
            $prices = [];
            foreach ($model->prices as $price) {
                if ($price->offer_duration_id === $duration->id && $price->is_available && in_array($price->branch_id, $active, true)) {
                    $prices['b'.$price->branch_id] = $price->price->toDecimalString();
                    $sold[$price->branch_id] = true;
                }
            }
            $distinct = array_unique(array_values($prices));
            $sameEverywhere = $sameEverywhere && count($distinct) <= 1;
            $prices['all'] = $distinct[0] ?? '';

            if ($model->kind === OfferKind::Pass && $duration->duration_value !== null && $duration->duration_unit !== null) {
                $this->validity = $duration->duration_value.'-'.$duration->duration_unit->value;
            }
            if ($model->kind === OfferKind::Trial && $duration->duration_value !== null && $duration->duration_unit !== null) {
                $this->trialLength = $duration->duration_value.'-'.$duration->duration_unit->value;
            }

            $rows[] = $this->row(
                'd'.$duration->id,
                $keepIds ? $duration->public_id : '',
                true,
                false,
                (string) ($duration->duration_value ?? ''),
                $duration->duration_unit->value ?? 'month',
                (string) ($duration->sessions ?? ''),
                $prices,
            );
        }

        // Les durées habituelles absentes restent proposées, décochées.
        foreach (self::PRESETS[$model->kind->value] ?? [] as [$size]) {
            $exists = false;
            foreach ($rows as $row) {
                $exists = $exists || ($model->kind === OfferKind::Membership
                    ? $row['value'] === (string) $size && $row['unit'] === 'month'
                    : $row['sessions'] === (string) $size);
            }
            if (! $exists) {
                $rows[] = $this->presetRow($model->kind, $size, false);
            }
        }
        usort($rows, fn (array $a, array $b): int => $this->size($a) <=> $this->size($b));
        foreach ($rows as &$row) {
            $row['preset'] = $row['id'] !== '' || $this->isPresetSize($model->kind, $row);
        }
        unset($row);

        $this->rows = $rows;
        $this->samePrice = $sameEverywhere;
        $this->branches = $sold !== [] ? array_map('intval', array_keys($sold)) : $active;
        sort($this->branches);
    }

    /**
     * @return list<array{key: string, id: string, on: bool, preset: bool, value: string, unit: string, sessions: string, prices: array<string, string>}>
     */
    private function presets(OfferKind $kind): array
    {
        if (! $kind->hasSeveralDurations()) {
            return [$this->row('r1', '', true, true, '', 'month', '')];
        }

        return array_map(fn (array $preset): array => $this->presetRow($kind, $preset[0], $preset[1]), self::PRESETS[$kind->value] ?? []);
    }

    /**
     * @return array{key: string, id: string, on: bool, preset: bool, value: string, unit: string, sessions: string, prices: array<string, string>}
     */
    private function presetRow(OfferKind $kind, int $size, bool $on): array
    {
        return $kind === OfferKind::Membership
            ? $this->row('m'.$size, '', $on, true, (string) $size, 'month', '')
            : $this->row('s'.$size, '', $on, true, '', 'month', (string) $size);
    }

    /**
     * @param  array<string, string>  $prices
     * @return array{key: string, id: string, on: bool, preset: bool, value: string, unit: string, sessions: string, prices: array<string, string>}
     */
    private function row(string $key, string $id, bool $on, bool $preset, string $value, string $unit, string $sessions, array $prices = []): array
    {
        return ['key' => $key, 'id' => $id, 'on' => $on, 'preset' => $preset, 'value' => $value, 'unit' => $unit, 'sessions' => $sessions, 'prices' => $prices + ['all' => '']];
    }

    /**
     * @param  array{value: string, unit: string, sessions: string}  $row
     */
    private function isPresetSize(OfferKind $kind, array $row): bool
    {
        foreach (self::PRESETS[$kind->value] ?? [] as [$size]) {
            if ($kind === OfferKind::Membership ? $row['value'] === (string) $size && $row['unit'] === 'month' : $row['sessions'] === (string) $size) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array{value: string, unit: string, sessions: string}  $row
     */
    private function size(array $row): int
    {
        if ($row['sessions'] !== '') {
            return (int) $row['sessions'];
        }

        return (int) $row['value'] * match ($row['unit']) {
            'day' => 1,
            'week' => 7,
            'year' => 365,
            default => 30,
        };
    }

    /**
     * « 2-month » → [2, DurationUnit::Month].
     *
     * @return array{0: int|null, 1: DurationUnit|null}
     */
    public static function length(string $value): array
    {
        [$count, $unit] = array_pad(explode('-', $value, 2), 2, '');

        return [self::int($count), DurationUnit::tryFrom($unit)];
    }

    private static function int(string $value): ?int
    {
        $value = trim($value);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
