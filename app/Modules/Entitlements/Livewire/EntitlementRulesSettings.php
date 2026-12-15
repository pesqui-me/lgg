<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Entitlements\Actions\CopyEntitlementRules;
use App\Modules\Entitlements\Actions\SwitchReminder;
use App\Modules\Entitlements\Actions\UpdateEntitlementRules;
use App\Modules\Entitlements\Data\PauseRules;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Queries\BranchRules;
use App\Modules\Entitlements\Queries\ReminderGrid;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Data\BranchCard;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Offers\OnlineRenewals;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Abonnements (direction) : les règles de pause, de renouvellement en ligne, de
 * prévente, ce que le gérant fait seul (jours offerts) et qui est prévenu, pour chaque succursale.
 * Chaque changement s'enregistre aussitôt ; l'accueil et le gérant les appliquent sans avoir à
 * les connaître (le tiroir « Mettre en pause » les montre déjà).
 */
#[Layout('layouts::admin')]
final class EntitlementRulesSettings extends Component
{
    private const string ABILITY = 'entitlements.manage_rules';

    /** Les colonnes de l'équipe changent des règles de notification. */
    private const string TEAM_ABILITY = 'notifications.manage_branch_rules';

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

    /** Un cran de plus ou de moins sur une durée (boutons − et +). */
    public function step(string $field, int $delta, BranchRules $rules, UpdateEntitlementRules $update, Branches $branches, BranchContext $context): void
    {
        $this->change($field, null, $delta, $rules, $update, $branches, $context);
    }

    /** Une durée tapée au clavier. */
    public function put(string $field, string $value, BranchRules $rules, UpdateEntitlementRules $update, Branches $branches, BranchContext $context): void
    {
        $days = filter_var(trim($value), FILTER_VALIDATE_INT);
        if ($days === false) {
            $this->reset('notice');
            $this->error = Translate::text('entitlements::entitlements.rules.whole_days');

            return;
        }
        $this->change($field, $days, 0, $rules, $update, $branches, $context);
    }

    public function flip(string $field, BranchRules $rules, UpdateEntitlementRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_unless(in_array($field, ['onePerMonth', 'medical', 'phoneRequests', 'renewOnline'], true), 404);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $now = $rules->pause($branch->id);
        if ($field === 'renewOnline') {
            $this->save($branch, $now, $rules->presaleDays($branch->id), $update, ! $rules->renewOnline($branch->id));

            return;
        }
        $next = match ($field) {
            'onePerMonth' => $now->switched(! $now->onePerMonth, $now->medical),
            'medical' => $now->switched($now->onePerMonth, ! $now->medical),
            default => $now->switched($now->onePerMonth, $now->medical, ! $now->phoneRequests),
        };
        $this->save($branch, $next, $rules->presaleDays($branch->id), $update);
    }

    /**
     * Une case de « Qui est prévenu, et quand » : le client (e-mail) ou un rôle de l'équipe.
     */
    public function notify(string $row, string $who, ReminderGrid $grid, SwitchReminder $switch, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_unless(in_array($row, ReminderGrid::rows(), true) && in_array($who, ReminderGrid::WHO, true), 404);
        abort_unless($who === 'client' || Gate::allows(self::TEAM_ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $now = $grid->state($row, $branch->id)[$who] ?? null;
        abort_if($now === null, 404);

        $this->reset('notice', 'error');
        try {
            $switch->handle($branch->id, $row, $who, ! $now, $this->actorId());
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('entitlements::entitlements.reminders.grid.'.($now ? 'off_' : 'on_').($who === 'client' ? 'client' : 'team'), [
            'who' => Translate::text('entitlements::entitlements.reminders.grid.who.'.$who),
        ]);
    }

    public function copy(CopyEntitlementRules $copy, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $others = $this->others($branch, $branches);
        if ($others === []) {
            return;
        }
        $this->reset('notice', 'error');
        try {
            $copy->handle($branch->id, array_map(fn (BranchCard $b): int => $b->id, $others), $this->actorId());
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('entitlements::entitlements.rules.copied', [
            'from' => $branch->name,
            'to' => implode(', ', array_map(fn (BranchCard $b): string => $b->name, $others)),
        ]);
    }

    public function render(BranchRules $rules, Branches $branches, BranchContext $context, ReminderGrid $grid): View
    {
        $list = $this->branches($branches, $context);
        $branch = collect($list)->firstWhere('id', $this->branchId) ?? ($list[0] ?? null);
        $pause = $branch instanceof BranchCard ? $rules->pause($branch->id) : null;
        $paymentsOn = $branch instanceof BranchCard && app()->bound(OnlineRenewals::class) && app(OnlineRenewals::class)->available($branch->id);

        return view('entitlements::livewire.rules', [
            'branches' => $list,
            'branch' => $branch,
            'pause' => $pause,
            'presale' => $branch instanceof BranchCard ? $rules->presaleDays($branch->id) : null,
            'renewOnline' => $branch instanceof BranchCard && $rules->renewOnline($branch->id),
            'giftMax' => $branch instanceof BranchCard ? $rules->giftMax($branch->id) : 0,
            'giftLimit' => BranchRules::GIFT_LIMIT,
            // Sans paiement en ligne actif, le bouton « Renouveler » ne s'affiche pas : on le dit.
            'paymentsOn' => $paymentsOn,
            // Qui est prévenu, et quand : aperçu des e-mails avec le lien de renouvellement s'il existe.
            'grid' => $branch instanceof BranchCard
                ? $grid->for($branch->id, $branch->name, app()->getLocale(), $paymentsOn && $rules->renewOnline($branch->id))
                : [],
            'canTeam' => Gate::allows(self::TEAM_ABILITY),
            'canAllRules' => Gate::allows('notifications.manage_rules') || Gate::allows(self::TEAM_ABILITY),
            'others' => $branch instanceof BranchCard ? $this->others($branch, $branches) : [],
            'limit' => BranchRules::LIMIT,
        ])->title(Translate::text('entitlements::entitlements.rules.title'));
    }

    private function change(string $field, ?int $value, int $delta, BranchRules $rules, UpdateEntitlementRules $update, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_unless(in_array($field, ['min', 'max', 'medicalMax', 'presale', 'gift'], true), 404);
        $branch = $this->branch((int) $this->branchId, $branches, $context);
        $pause = $rules->pause($branch->id);
        $presale = $rules->presaleDays($branch->id);

        if ($field === 'gift') {
            $gift = max(0, min(BranchRules::GIFT_LIMIT, ($value ?? $rules->giftMax($branch->id)) + $delta));
            $this->save($branch, $pause, $presale, $update, giftMax: $gift);

            return;
        }
        if ($field === 'presale') {
            $presale = max(1, min(BranchRules::LIMIT, ($value ?? $presale) + $delta));
        } else {
            $current = match ($field) {
                'min' => $pause->min,
                'max' => $pause->max,
                default => $pause->medicalMax,
            };
            $pause = $pause->adjusted($field, ($value ?? $current) + $delta, BranchRules::LIMIT);
        }
        $this->save($branch, $pause, $presale, $update);
    }

    private function save(BranchCard $branch, PauseRules $pause, int $presale, UpdateEntitlementRules $update, ?bool $renewOnline = null, ?int $giftMax = null): void
    {
        $this->reset('notice', 'error');
        try {
            $update->handle($branch->id, $pause, $presale, $this->actorId(), $renewOnline, $giftMax);
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('entitlements::entitlements.rules.saved', ['branch' => $branch->name]);
    }

    /**
     * Les autres succursales, vers lesquelles on peut recopier ces règles.
     *
     * @return list<BranchCard>
     */
    private function others(BranchCard $branch, Branches $branches): array
    {
        return array_values(array_filter($branches->directory(), fn (BranchCard $b): bool => $b->id !== $branch->id));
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
