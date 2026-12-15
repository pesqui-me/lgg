<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Entitlements\Actions\BranchToday;
use App\Modules\Entitlements\Actions\CancelBranchClosure;
use App\Modules\Entitlements\Actions\CloseBranch;
use App\Modules\Entitlements\Enums\ClosureReason;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\BranchClosure;
use App\Modules\Entitlements\Queries\ClosurePlan;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * « Fermeture exceptionnelle », dans Réglages › Abonnements (direction) : on choisit les jours et
 * le motif, on lit combien d'abonnements reculent et de combien, puis on confirme. Les fermetures
 * notées restent listées ; celles à venir s'annulent jusqu'à la veille.
 */
final class BranchClosures extends Component
{
    private const string ABILITY = 'entitlements.manage_rules';

    /** Les fermetures passées restent listées tant de jours. */
    private const int LIST_DAYS = 90;

    #[Locked]
    public int $branchId;

    public bool $open = false;

    public string $from = '';

    public string $to = '';

    public string $reason = 'holiday';

    public string $detail = '';

    public string $done = '';

    public string $error = '';

    /** La fermeture dont on demande l'annulation (confirmation sur la ligne). */
    public string $asking = '';

    public function mount(int $branchId, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->branchId = $branchId;
        $this->allowed($branches, $context);
    }

    public function toggle(BranchToday $today): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->open = ! $this->open;
        $this->reset('done', 'error', 'detail', 'asking');
        $this->reason = ClosureReason::Holiday->value;
        $tomorrow = $today->handle($this->branchId)->addDay()->toDateString();
        $this->from = $tomorrow;
        $this->to = $tomorrow;
    }

    public function updatedFrom(): void
    {
        // Un seul jour par défaut : la fin suit le début tant qu'elle était avant lui.
        if ($this->date($this->from) !== null && ($this->date($this->to) === null || $this->to < $this->from)) {
            $this->to = $this->from;
        }
    }

    public function close(CloseBranch $close, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->allowed($branches, $context);
        $this->reset('error', 'done');
        $from = $this->date($this->from);
        $to = $this->date($this->to);
        $reason = ClosureReason::tryFrom($this->reason);
        if ($from === null || $to === null || $reason === null) {
            $this->error = __('entitlements::entitlements.errors.closure_date_invalid');

            return;
        }
        try {
            $closure = $close->handle($this->branchId, $from, $to, $reason, $this->detail, $this->actorId());
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $given = $closure->rights()->get();
        $this->done = $given->isEmpty()
            ? EntitlementRefused::oneDot(__('entitlements::entitlements.closures.done_none', ['dates' => CloseBranch::dates($closure)]))
            : trans_choice('entitlements::entitlements.closures.done', $given->count(), [
                'count' => $given->count(),
                'added' => self::added((int) $given->min('days'), (int) $given->max('days')),
                'branch' => $branch,
                'reason' => $closure->reason->label(),
            ]);
        $this->open = false;
        $this->reset('detail');
    }

    public function ask(string $closure): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->asking = $closure;
        $this->reset('done', 'error');
    }

    public function keep(): void
    {
        $this->reset('asking');
    }

    public function cancel(string $closure, CancelBranchClosure $cancel, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->allowed($branches, $context);
        $this->reset('done', 'error', 'asking');
        $found = BranchClosure::query()->withoutGlobalScope('branch')->where('branch_id', $this->branchId)->where('public_id', $closure)->first();
        abort_if($found === null, 404);
        try {
            $cancel->handle($found, $this->actorId());
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->done = __('entitlements::entitlements.closures.cancelled_done', ['dates' => CloseBranch::dates($found)]);
    }

    public function render(ClosurePlan $plan, CloseBranch $close, BranchToday $today, StaffDirectory $staff, Branches $branches): View
    {
        $now = $today->handle($this->branchId);
        $branch = $branches->names([$this->branchId])[$this->branchId] ?? '';
        $preview = null;
        $refusal = null;
        $from = $this->date($this->from);
        $to = $this->date($this->to);
        $reason = ClosureReason::tryFrom($this->reason) ?? ClosureReason::Holiday;
        if ($this->open && $from !== null && $to !== null) {
            // Le motif « Autre » sans précision ne bloque pas l'aperçu : le bouton le dira.
            $refusal = $close->refusal($this->branchId, $from, $to, $reason === ClosureReason::Other ? ClosureReason::Holiday : $reason)?->getMessage();
            $preview = $refusal === null ? $plan->preview($this->branchId, $from, $to) : null;
        }

        $closures = BranchClosure::query()->withoutGlobalScope('branch')
            ->withCount('rights')
            ->withMax('rights', 'days')
            ->withMin('rights', 'days')
            ->where('branch_id', $this->branchId)
            ->whereDate('ends_on', '>=', $now->subDays(self::LIST_DAYS)->toDateString())
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->get();
        $names = $staff->names(array_values(array_filter($closures->pluck('created_by')->all(), is_int(...))));

        return view('entitlements::livewire.closures', [
            'branch' => $branch,
            'reasons' => ClosureReason::cases(),
            'needsDetail' => $reason === ClosureReason::Other,
            'preview' => $preview,
            'refusal' => $refusal,
            'span' => $from !== null && $to !== null && $to->gte($from)
                ? CloseBranch::between($from, $to).' · '.trans_choice('entitlements::entitlements.closures.closed_days', (int) $from->diffInDays($to) + 1, ['count' => (int) $from->diffInDays($to) + 1])
                : null,
            'days' => $preview === null ? '' : self::span($preview['min'], $preview['max']),
            'closures' => $closures->map(fn (BranchClosure $c): array => [
                'id' => $c->public_id,
                'dates' => CloseBranch::dates($c),
                'reason' => $c->reason->label(),
                'detail' => $c->detail,
                'rights' => (int) $c->getAttribute('rights_count'),
                'days' => self::span((int) $c->getAttribute('rights_min_days'), (int) $c->getAttribute('rights_max_days')),
                'by' => $c->created_by === null ? null : ($names[$c->created_by] ?? null),
                'on' => $c->created_at->settings(['locale' => app()->getLocale()])->isoFormat('D MMM'),
                'cancelled' => $c->cancelled_at !== null,
                'upcoming' => $c->starts_on->gt($now),
                'cancellable' => $c->cancelled_at === null && $c->starts_on->gt($now),
            ])->all(),
            'min' => $now->subDays(CloseBranch::PAST_DAYS)->toDateString(),
            'max' => $now->addDays(CloseBranch::AHEAD_DAYS)->toDateString(),
        ]);
    }

    private static function span(int $min, int $max): string
    {
        return CloseBranch::daysText($min, $max);
    }

    /** « 3 jours ajoutés », ou « jusqu'à 3 jours ajoutés ». */
    private static function added(int $min, int $max): string
    {
        $added = trans_choice('entitlements::entitlements.closures.added', $max, ['count' => $max]);

        return $min === $max ? $added : __('entitlements::entitlements.closures.added_upto', ['added' => $added]);
    }

    private function date(string $value): ?CarbonImmutable
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, (string) config('app.timezone'));

        return $date instanceof CarbonImmutable && $date->toDateString() === $value ? $date : null;
    }

    /** La succursale doit être l'une de celles que cette personne règle ; son nom. */
    private function allowed(Branches $branches, BranchContext $context): string
    {
        if ($context->isSet() && $context->id() !== $this->branchId) {
            abort(404);
        }
        $name = $branches->names([$this->branchId])[$this->branchId] ?? null;
        abort_if($name === null, 404);

        return $name;
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
