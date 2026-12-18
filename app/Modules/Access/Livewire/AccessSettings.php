<?php

declare(strict_types=1);

namespace App\Modules\Access\Livewire;

use App\Modules\Access\Actions\UpdateAccessRules;
use App\Modules\Access\Exceptions\AccessRefused;
use App\Modules\Access\Queries\AccessRules;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Data\BranchCard;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Accès (direction) : pour chaque salle, si le 2e passage de la carte note la sortie, et
 * après combien de temps un client sans sortie notée quitte « En salle ». Chaque changement
 * s'enregistre aussitôt.
 */
#[Layout('layouts::admin')]
final class AccessSettings extends Component
{
    private const string ABILITY = 'access.configure';

    public ?int $branchId = null;

    public string $notice = '';

    public string $error = '';

    public function mount(Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->branchId = $this->branches($branches, $context)[0]->id ?? null;
    }

    public function pick(int $branchId, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->branchId = $this->branch($branchId, $branches, $context)->id;
        $this->reset('notice', 'error');
    }

    public function flipExit(AccessRules $rules, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, exitOnRescan: ! $rules->exitOnRescan($branch->id), by: self::actor()));
    }

    public function stay(int $minutes, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, stayMinutes: $minutes, by: self::actor()));
    }

    public function flipLetIn(AccessRules $rules, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, by: self::actor(), letIn: ! $rules->letIn($branch->id)));
    }

    public function letInFree(int $times, UpdateAccessRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $this->save($branch, fn () => $update->handle($branch->id, by: self::actor(), letInFree: $times));
    }

    public function render(AccessRules $rules, Branches $branches, BranchContext $context): View
    {
        $list = $this->branches($branches, $context);
        $branch = collect($list)->firstWhere('id', $this->branchId) ?? ($list[0] ?? null);

        return view('access::livewire.settings', [
            'branches' => $list,
            'branch' => $branch,
            'exitOnRescan' => $branch instanceof BranchCard && $rules->exitOnRescan($branch->id),
            'stay' => $branch instanceof BranchCard ? $rules->stayMinutes($branch->id) : AccessRules::DEFAULT_STAY,
            'choices' => AccessRules::STAY_CHOICES,
            'letIn' => $branch instanceof BranchCard && $rules->letIn($branch->id),
            'letInFree' => $branch instanceof BranchCard ? $rules->letInFree($branch->id) : AccessRules::DEFAULT_LET_IN_FREE,
            'freeChoices' => AccessRules::LET_IN_FREE_CHOICES,
        ])->title(Translate::text('access::access.settings.title'));
    }

    private function save(BranchCard $branch, callable $change): void
    {
        $this->reset('notice', 'error');
        try {
            $change();
        } catch (AccessRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('access::access.settings.saved', ['branch' => $branch->name]);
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

        return array_values(array_filter($all, fn (BranchCard $b): bool => $b->id === $context->id()));
    }

    private static function actor(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
