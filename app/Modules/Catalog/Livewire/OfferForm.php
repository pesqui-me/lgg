<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Actions\UpdateOffer;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Models\Offer;
use App\Modules\Catalog\Models\OfferPrice;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Création ou modification d'une offre, et ses prix par succursale.
 * La direction modifie l'offre ; un gérant ne fixe que le prix de sa succursale.
 */
#[Layout('layouts::admin')]
final class OfferForm extends Component
{
    public ?string $publicId = null;

    public string $code = '';

    /** @var array<string, string> */
    public array $name = [];

    /** @var array<string, string> */
    public array $description = [];

    public string $kind = 'membership';

    public string $durationValue = '1';

    public string $durationUnit = 'month';

    public string $sessions = '';

    public bool $allBranchesAccess = false;

    public bool $isPublic = true;

    public string $sortOrder = '0';

    /** @var array<int, array{amount: string, available: bool}> */
    public array $prices = [];

    public function mount(BranchContext $context, Branches $branches, ?string $offer = null): void
    {
        abort_unless(Gate::any(['catalog.manage_offers', 'catalog.manage_branch_prices']), 403);

        if ($offer === null) {
            abort_unless(Gate::allows('catalog.manage_offers'), 403);

            return;
        }

        $model = Offer::withTrashed()->where('public_id', $offer)->firstOrFail();
        $this->publicId = $model->public_id;
        $this->code = $model->code;
        $this->name = $model->name->values;
        $this->description = $model->description->values;
        $this->kind = $model->kind->value;
        $this->durationValue = (string) ($model->duration_value ?? '');
        $this->durationUnit = $model->duration_unit->value ?? 'month';
        $this->sessions = (string) ($model->sessions ?? '');
        $this->allBranchesAccess = $model->all_branches_access;
        $this->isPublic = $model->is_public;
        $this->sortOrder = (string) $model->sort_order;

        $existing = $model->prices()->get()->keyBy('branch_id');
        foreach ($this->branchIds($context, $branches) as $branchId) {
            $price = $existing->get($branchId);
            $this->prices[$branchId] = [
                'amount' => $price instanceof OfferPrice ? $price->price->toDecimalString() : '',
                'available' => $price instanceof OfferPrice ? $price->is_available : true,
            ];
        }
    }

    public function save(CreateOffer $create, UpdateOffer $update): void
    {
        abort_unless(Gate::allows('catalog.manage_offers'), 403);
        $this->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['array'],
            'name.*' => ['nullable', 'string', 'max:120'],
            'description.*' => ['nullable', 'string', 'max:2000'],
            'kind' => ['required', 'in:'.implode(',', array_column(OfferKind::cases(), 'value'))],
            'durationValue' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'durationUnit' => ['required', 'in:'.implode(',', array_column(DurationUnit::cases(), 'value'))],
            'sessions' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'sortOrder' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $input = new OfferInput(
            $this->code,
            $this->name,
            OfferKind::from($this->kind),
            $this->durationValue === '' ? null : (int) $this->durationValue,
            DurationUnit::from($this->durationUnit),
            $this->sessions === '' ? null : (int) $this->sessions,
            $this->description,
            $this->allBranchesAccess,
            $this->isPublic,
            (int) $this->sortOrder,
        );

        try {
            if ($this->publicId === null) {
                $offer = $create->handle($input);
                session()->flash('catalog.saved', Translate::text('catalog::catalog.form.created'));
                $this->redirect(route('catalog.offers.edit', $offer->public_id), navigate: true);

                return;
            }

            $update->handle(Offer::withTrashed()->where('public_id', $this->publicId)->firstOrFail(), $input);
        } catch (InvalidOffer $e) {
            $this->addError($e->field, $e->getMessage());

            return;
        }

        session()->flash('catalog.saved', Translate::text('catalog::catalog.form.saved'));
    }

    public function savePrice(int $branchId, SetOfferPrice $setPrice, BranchContext $context, Branches $branches): void
    {
        abort_unless(Gate::allows('catalog.manage_branch_prices'), 403);
        abort_unless($this->publicId !== null && in_array($branchId, $this->branchIds($context, $branches), true), 403);

        $row = $this->prices[$branchId] ?? ['amount' => '', 'available' => true];
        $offer = Offer::query()->where('public_id', $this->publicId)->firstOrFail();

        try {
            $price = $setPrice->handle($offer, $branchId, $row['amount'], $row['available'], $this->actorId());
        } catch (InvalidOffer $e) {
            $this->addError('prices.'.$branchId.'.amount', $e->getMessage());

            return;
        }

        $this->prices[$branchId]['amount'] = $price?->price->toDecimalString() ?? '';
        session()->flash('catalog.saved', Translate::text($price === null ? 'catalog::catalog.form.price_removed' : 'catalog::catalog.form.price_saved'));
    }

    public function render(Branches $branches, Settings $settings, BranchContext $context): View
    {
        $title = $this->publicId === null
            ? Translate::text('catalog::catalog.form.title_new')
            : Translate::text('catalog::catalog.form.title_edit', ['code' => $this->code]);

        return view('catalog::livewire.offer-form', [
            'canEdit' => Gate::allows('catalog.manage_offers'),
            'canPrice' => Gate::allows('catalog.manage_branch_prices'),
            'branchNames' => $branches->names($this->branchIds($context, $branches)),
            'currency' => (string) $settings->get('organization.currency', $context->id()),
            'locales' => (array) config('app.supported_locales', ['fr']),
            'kinds' => OfferKind::cases(),
            'units' => DurationUnit::cases(),
            'archived' => $this->publicId !== null && Offer::onlyTrashed()->where('public_id', $this->publicId)->exists(),
        ])->title($title);
    }

    /**
     * Succursale choisie dans l'en-tête, sinon toutes (vue consolidée de la direction).
     *
     * @return list<int>
     */
    private function branchIds(BranchContext $context, Branches $branches): array
    {
        $current = $context->id();

        return $current !== null ? [$current] : $branches->activeIds();
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
