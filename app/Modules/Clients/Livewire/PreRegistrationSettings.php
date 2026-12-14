<?php

declare(strict_types=1);

namespace App\Modules\Clients\Livewire;

use App\Modules\Clients\Actions\SwitchPreRegistration;
use App\Modules\Clients\Queries\PendingPreRegistrations;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\BranchCard;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Pré-inscription : ouvrir ou fermer la page publique de chaque succursale,
 * son lien, son QR code et l'affiche A4 à imprimer. Réservé à la direction.
 */
#[Layout('layouts::admin')]
final class PreRegistrationSettings extends Component
{
    private const string ABILITY = 'organization.manage_branch_settings';

    public string $notice = '';

    public function mount(): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
    }

    public function toggle(int $branchId, SwitchPreRegistration $switch, Settings $settings, Branches $branches, BranchContext $context): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $branch = collect($this->branches($branches, $context))->firstWhere('id', $branchId);
        abort_if($branch === null, 404);

        $open = $settings->get(SwitchPreRegistration::SETTING, $branchId) !== true;
        $id = auth()->id();
        $switch->handle($branchId, $open, is_int($id) ? $id : null);
        $this->notice = Translate::text('clients::clients.pre_settings.notice_'.($open ? 'opened' : 'closed'), ['branch' => $branch->name]);
    }

    public function render(Settings $settings, Branches $branches, BranchContext $context, PendingPreRegistrations $pending): View
    {
        $waiting = $pending->perBranch();
        $rows = array_map(fn (BranchCard $branch): array => [
            'branch' => $branch,
            'open' => $settings->get(SwitchPreRegistration::SETTING, $branch->id) === true,
            'url' => route('clients.pre.form', ['club' => mb_strtolower($branch->code)]),
            'poster' => route('settings.pre-registration.poster', ['club' => mb_strtolower($branch->code)]),
            'waiting' => $waiting[$branch->id] ?? 0,
        ], $this->branches($branches, $context));

        return view('clients::livewire.pre-settings', ['rows' => $rows])
            ->title(Translate::text('clients::clients.pre_settings.title'));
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
}
