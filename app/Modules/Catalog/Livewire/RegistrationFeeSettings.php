<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Livewire;

use App\Modules\Catalog\Actions\SetRegistrationFee;
use App\Modules\Catalog\Contracts\Offers;
use App\Modules\Catalog\Data\OfferSummary;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Exceptions\InvalidOffer;
use App\Modules\Catalog\Queries\RegistrationFees;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\BranchCard;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Frais d'inscription : pour chaque succursale, les demander ou non, et leur montant.
 * Réservé à la direction. Désactivés au départ ; coupés, le montant est gardé.
 */
#[Layout('layouts::admin')]
final class RegistrationFeeSettings extends Component
{
    private const string ABILITY = 'catalog.manage_offers';

    /** @var array<int, string> succursale => montant saisi */
    public array $amounts = [];

    /** Succursale qu'on active et dont le montant reste à saisir. */
    public ?int $opening = null;

    public string $notice = '';

    public string $error = '';

    public ?int $errorBranch = null;

    public function mount(RegistrationFees $fees, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        foreach ($this->branches($branches, $context) as $branch) {
            $this->amounts[$branch->id] = $fees->savedAmount($branch->id)?->toDecimalString() ?? '';
        }
    }

    /** Coupe les frais, ou les active : avec un montant déjà connu tout de suite, sinon on le demande. */
    public function toggle(int $branchId, RegistrationFees $fees, SetRegistrationFee $set, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch($branchId, $branches, $context);
        $this->reset('notice', 'error', 'errorBranch');

        if ($fees->forBranch($branchId) !== null || $this->opening === $branchId) {
            $set->handle($branchId, false, by: $this->actorId());
            $this->opening = null;
            $this->notice = Translate::text('catalog::catalog.fee.notice_off', ['branch' => $branch->name]);

            return;
        }
        if (trim($this->amounts[$branchId] ?? '') === '') {
            $this->opening = $branchId;

            return;
        }
        $this->save($branchId, $set, $branches, $context);
    }

    public function save(int $branchId, SetRegistrationFee $set, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch($branchId, $branches, $context);
        $this->reset('notice', 'error', 'errorBranch');
        try {
            $amount = $set->handle($branchId, true, $this->amounts[$branchId] ?? '', $this->actorId());
        } catch (InvalidOffer $e) {
            $this->error = $e->getMessage();
            $this->errorBranch = $branchId;

            return;
        }
        $this->opening = null;
        $this->amounts[$branchId] = $amount?->toDecimalString() ?? '';
        $this->notice = Translate::text('catalog::catalog.fee.notice_on', ['branch' => $branch->name, 'amount' => $amount?->format(app()->getLocale()) ?? '']);
    }

    public function render(RegistrationFees $fees, Branches $branches, BranchContext $context, Offers $offers, Settings $settings): View
    {
        $locale = app()->getLocale();
        $currency = (string) $settings->get('organization.currency');
        $rows = [];
        foreach ($this->branches($branches, $context) as $branch) {
            $fee = $fees->forBranch($branch->id);
            $rows[] = [
                'branch' => $branch,
                'fee' => $fee,
                'on' => $fee !== null,
                'open' => $fee !== null || $this->opening === $branch->id,
                'example' => $this->example($offers->forBranch($branch->id, $locale)),
            ];
        }

        return view('catalog::livewire.registration-fee', [
            'rows' => $rows,
            'symbol' => trim((string) preg_replace('/[\d\s\x{00a0}\x{202f},.]+/u', ' ', Money::of(0, $currency)->format($locale))),
            'locale' => $locale,
        ])->title(Translate::text('catalog::catalog.fee.title'));
    }

    /**
     * L'abonnement le moins cher de la succursale (sinon un carnet), pour l'exemple de reçu.
     *
     * @param  list<OfferSummary>  $summaries
     */
    private function example(array $summaries): ?OfferSummary
    {
        $best = null;
        foreach ([OfferKind::Membership, OfferKind::Pass] as $kind) {
            foreach ($summaries as $summary) {
                if ($summary->kind === $kind && ($best === null || $summary->price->lessThan($best->price))) {
                    $best = $summary;
                }
            }
            if ($best !== null) {
                return $best;
            }
        }

        return null;
    }

    private function branch(int $branchId, Branches $branches, BranchContext $context): BranchCard
    {
        $branch = collect($this->branches($branches, $context))->firstWhere('id', $branchId);
        abort_if(! $branch instanceof BranchCard, 404);

        return $branch;
    }

    /**
     * La succursale courante, ou toutes en vue consolidée.
     *
     * @return list<BranchCard>
     */
    private function branches(Branches $branches, BranchContext $context): array
    {
        $all = $branches->directory();
        if (! $context->isSet()) {
            return $all;
        }

        return array_values(array_filter($all, fn (BranchCard $branch): bool => $branch->id === $context->id()));
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
