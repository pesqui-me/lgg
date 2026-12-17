<?php

declare(strict_types=1);

namespace App\Modules\Finance\Livewire;

use App\Modules\Finance\Actions\ArchiveAccount;
use App\Modules\Finance\Actions\CloseMonth;
use App\Modules\Finance\Actions\CreateStarterAccounts;
use App\Modules\Finance\Actions\RestoreAccount;
use App\Modules\Finance\Actions\ReviewCategory;
use App\Modules\Finance\Actions\SaveAccount;
use App\Modules\Finance\Actions\SaveApprovalRule;
use App\Modules\Finance\Actions\SaveCategory;
use App\Modules\Finance\Actions\SaveFinanceRule;
use App\Modules\Finance\Actions\SetBudget;
use App\Modules\Finance\Actions\SetCategoryApproval;
use App\Modules\Finance\Actions\SetCategoryLedgerAccount;
use App\Modules\Finance\Actions\SetOpeningBalance;
use App\Modules\Finance\Actions\SetPaymentRoute;
use App\Modules\Finance\Data\AccountInput;
use App\Modules\Finance\Enums\AccountKind;
use App\Modules\Finance\Enums\AccountProvider;
use App\Modules\Finance\Enums\CategoryApproval;
use App\Modules\Finance\Enums\CategoryFlow;
use App\Modules\Finance\Enums\RoutedMethod;
use App\Modules\Finance\Exceptions\FinanceRefused;
use App\Modules\Finance\Models\Account;
use App\Modules\Finance\Models\Category;
use App\Modules\Finance\Queries\ApprovalRules;
use App\Modules\Finance\Queries\Balances;
use App\Modules\Finance\Queries\Closings;
use App\Modules\Finance\Queries\FinanceRules;
use App\Modules\Finance\Queries\PaymentRoutes;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Réglages › Trésorerie (direction) : les comptes (créer, renommer, solde de départ, archiver) et
 * où arrivent les paiements de la caisse, pour toutes les salles ou salle par salle.
 */
#[Layout('layouts::admin')]
final class FinanceSettings extends Component
{
    private const string ABILITY = 'finance.configure';

    /** '' : fermé ; 'new' : nouveau compte ; sinon le public_id du compte ouvert. */
    public string $editing = '';

    public string $kind = 'safe';

    public string $provider = '';

    public string $name = '';

    public string $detail = '';

    /** '' : commun ; sinon l'id de la salle. */
    public string $branch = '';

    public bool $managersSee = true;

    public string $opening = '';

    public bool $showArchived = false;

    public string $notice = '';

    /** La catégorie qu'on renomme (son id public), ou « new:<groupe> », « group:<out|in> » pour en créer une. */
    public string $catEditing = '';

    public string $catName = '';

    public string $catFlow = 'out';

    public bool $showArchivedCategories = false;

    public string $error = '';

    public string $errorField = '';

    public function mount(): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
    }

    public function newAccount(): void
    {
        $this->reset('kind', 'provider', 'name', 'detail', 'branch', 'managersSee', 'opening', 'error', 'errorField', 'notice');
        $this->editing = 'new';
    }

    public function editAccount(string $publicId, Balances $balances): void
    {
        $account = Account::query()->where('public_id', $publicId)->regular()->first();
        abort_if($account === null, 404);
        $this->reset('error', 'errorField', 'notice');
        $this->editing = $account->public_id;
        $this->kind = $account->kind->value;
        $this->provider = $account->provider->value ?? '';
        $this->name = $account->name?->in() ?? '';
        $this->detail = (string) $account->detail;
        $this->branch = $account->branch_id === null ? '' : (string) $account->branch_id;
        $this->managersSee = $account->managers_see;
        $this->opening = (string) Money::of($balances->opening($account->id), $account->currency)->toDecimalString();
    }

    public function pickKind(string $kind): void
    {
        abort_if(AccountKind::tryFrom($kind) === null, 404);
        $this->kind = $kind;
        $providers = AccountKind::from($kind)->providers();
        if (AccountProvider::tryFrom($this->provider)?->kind() !== AccountKind::from($kind)) {
            $this->provider = $providers === [] ? '' : $providers[0]->value;
        }
    }

    public function close(): void
    {
        $this->reset('editing', 'error', 'errorField');
    }

    public function saveAccount(SaveAccount $save, SetOpeningBalance $opening): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $kind = AccountKind::tryFrom($this->kind);
        abort_if($kind === null, 404);
        $input = new AccountInput(
            $kind,
            $this->name,
            $this->branch === '' ? null : (int) $this->branch,
            AccountProvider::tryFrom($this->provider),
            $this->detail,
            $this->managersSee,
            $this->editing === 'new' ? $this->opening : '',
            $this->actorId(),
        );
        try {
            $account = DB::transaction(function () use ($save, $opening, $input): Account {
                $account = $save->handle($input, $this->editing === 'new' ? null : $this->editing);
                if ($this->editing !== 'new') {
                    $opening->handle($account->public_id, $this->opening, $this->actorId());
                }

                return $account;
            });
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = $e->field;

            return;
        }
        $this->notice = Translate::text($this->editing === 'new' ? 'finance::finance.settings.created' : 'finance::finance.settings.saved', ['account' => $account->title()]);
        $this->reset('editing', 'error', 'errorField');
    }

    public function archive(string $publicId, ArchiveAccount $archive): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        try {
            $account = $archive->handle($publicId);
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('finance::finance.settings.archived_done', ['account' => $account->title()]);
        $this->reset('editing', 'error', 'errorField');
    }

    public function restore(string $publicId, RestoreAccount $restore): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        try {
            $account = $restore->handle($publicId);
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('finance::finance.settings.restored', ['account' => $account->title()]);
    }

    public function startAccounts(CreateStarterAccounts $starter): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        try {
            $made = $starter->handle($this->actorId());
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->notice = Translate::text('finance::finance.settings.started', ['count' => count($made)]);
    }

    /** Une case de la grille « Où arrivent les paiements » ; '' : reprendre le choix au-dessus. */
    public function setRoute(string $scope, string $method, string $account, SetPaymentRoute $route): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $routed = RoutedMethod::tryFrom($method);
        abort_if($routed === null || ($scope !== 'all' && ! ctype_digit($scope)), 404);
        try {
            $route->handle($scope === 'all' ? null : (int) $scope, $routed, $account === '' ? null : $account, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'route';

            return;
        }
        $this->reset('error', 'errorField');
        $this->notice = Translate::text('finance::finance.settings.route_saved', ['method' => $routed->label()]);
    }

    /**
     * Une case de « Règles » : to_safe = 'hand' | 'safe', held = un nombre de jours ; '' : reprendre la
     * valeur du dessus.
     */
    public function setRule(string $scope, string $field, string $value, SaveFinanceRule $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_if(! array_key_exists($field, FinanceRules::FIELDS) || ($scope !== 'all' && ! ctype_digit($scope)), 404);
        $typed = match (true) {
            $value === '' => null,
            $field === 'to_safe' => $value === 'safe',
            $field === 'receipt', $field === 'bill', $field === 'budget' => ctype_digit($value) ? (int) $value : -1,
            default => ctype_digit($value) ? (int) $value : -1,
        };
        try {
            $save->handle($scope === 'all' ? null : (int) $scope, $field, $typed, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'rule';

            return;
        }
        $this->reset('error', 'errorField');
        $this->notice = Translate::text('finance::finance.settings.rules.saved');
    }

    /** Clôture (ou rouvre) un mois passé, AAAA-MM. */
    public function closeMonth(string $month, bool $close, CloseMonth $action): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        try {
            $action->handle($month, $this->actorId(), $close);
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'closing';

            return;
        }
        $label = SetBudget::month($month)->settings(['locale' => app()->getLocale()])->isoFormat('MMMM YYYY');
        $this->notice = Translate::text($close ? 'finance::finance.closing.closed_done' : 'finance::finance.closing.reopened_done', ['month' => $label]);
    }

    public function setApproval(string $scope, string $field, string $value, SaveApprovalRule $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        abort_if(! array_key_exists($field, ApprovalRules::FIELDS) || ($scope !== 'all' && ! ctype_digit($scope)), 404);
        $typed = match (true) {
            $value === '' => null,
            in_array($field, ['free', 'manager'], true) => ctype_digit($value) ? (int) $value : -1,
            default => $value === 'yes',
        };
        try {
            $save->handle($scope === 'all' ? null : (int) $scope, $field, $typed, $this->actorId());
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'approval';

            return;
        }
        $this->reset('error', 'errorField');
        $this->notice = Translate::text('finance::finance.settings.rules.saved');
    }

    /** Le compte SYSCOHADA d'une catégorie, tapé dans sa ligne (vide : le retirer). */
    public function setLedgerAccount(string $publicId, string $value, SetCategoryLedgerAccount $set): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        try {
            $category = $set->handle($publicId, $value);
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'category';

            return;
        }
        $this->reset('error', 'errorField');
        $this->notice = Translate::text('finance::finance.settings.categories.ledger_saved', ['category' => $category->title()]);
    }

    public function setCategoryApproval(string $publicId, string $value, SetCategoryApproval $set): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        if ($publicId === '') {
            return;
        }
        $approval = $value === '' ? null : CategoryApproval::tryFrom($value);
        abort_if($value !== '' && $approval === null, 404);
        try {
            $category = $set->handle($publicId, $approval);
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'approval';

            return;
        }
        $this->reset('error', 'errorField');
        $this->notice = Translate::text('finance::finance.settings.approvals.exception_saved', ['name' => $category->title()]);
    }

    public function editCategory(string $target): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $this->catEditing = $target;
        $category = Category::query()->where('public_id', $target)->first();
        $this->catName = $category?->title() ?? '';
        $this->reset('error', 'errorField');
    }

    public function closeCategory(): void
    {
        $this->reset('catEditing', 'catName', 'error', 'errorField');
    }

    public function saveCategory(SaveCategory $save): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        $flow = CategoryFlow::tryFrom($this->catFlow) ?? CategoryFlow::Out;
        try {
            if (str_starts_with($this->catEditing, 'group:')) {
                $made = $save->handle(null, CategoryFlow::tryFrom(substr($this->catEditing, 6)) ?? $flow, '', $this->catName, $this->actorId());
            } elseif (str_starts_with($this->catEditing, 'new:')) {
                $parent = Category::query()->where('public_id', substr($this->catEditing, 4))->firstOrFail();
                $made = $save->handle(null, $parent->flow, $parent->public_id, $this->catName, $this->actorId());
            } else {
                $current = Category::query()->with('parent')->where('public_id', $this->catEditing)->firstOrFail();
                $made = $save->handle($current->public_id, $current->flow, $current->parent->public_id ?? '', $this->catName, $this->actorId());
            }
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'category';

            return;
        }
        $this->notice = Translate::text('finance::finance.settings.categories.saved', ['name' => $made->title()]);
        $this->closeCategory();
    }

    public function reviewCategory(string $publicId, string $decision, ReviewCategory $review): void
    {
        abort_unless(Gate::allows(self::ABILITY), 403);
        try {
            $category = $review->handle($publicId, $decision);
        } catch (FinanceRefused $e) {
            $this->error = $e->getMessage();
            $this->errorField = 'category';

            return;
        }
        $this->notice = Translate::text('finance::finance.settings.categories.'.$decision.'_done', ['name' => $category->title()]);
    }

    public function render(Branches $branches, Balances $balances, PaymentRoutes $routes, FinanceRules $rules, StaffDirectory $staff, ApprovalRules $approvals, Closings $closings, Settings $settings): View
    {
        $names = $branches->names();
        $accounts = Account::query()->regular()
            ->when(! $this->showArchived, fn ($q) => $q->whereNull('archived_at'))
            ->orderByRaw('branch_id IS NULL')->orderBy('branch_id')->orderBy('id')->get()
            ->filter(fn (Account $a): bool => $a->branch_id === null || isset($names[$a->branch_id]))->values();
        $sums = $balances->many($accounts->map(fn (Account $a): int => $a->id)->values()->all());
        $openings = [];
        foreach ($accounts as $a) {
            $openings[$a->id] = Money::of($balances->opening($a->id), $a->currency);
        }
        $open = $accounts->filter(fn (Account $a): bool => ! $a->isArchived());

        // La grille : pour chaque moyen et chaque colonne, le réglage posé et le compte qui recevra.
        $grid = [];
        foreach (RoutedMethod::cases() as $method) {
            $all = $routes->route(null, $method);
            $cells = ['all' => [
                'chosen' => $all !== null && $routes->usable($all->account, null) ? $all->account->public_id : '',
                'options' => $open->filter(fn (Account $a): bool => $a->branch_id === null)->values(),
                'result' => null,
            ]];
            foreach ($names as $id => $branchName) {
                $own = $routes->route($id, $method);
                $cells[(string) $id] = [
                    'chosen' => $own !== null && $routes->usable($own->account, $id) ? $own->account->public_id : '',
                    'options' => $open->filter(fn (Account $a): bool => $a->branch_id === null || $a->branch_id === $id)->values(),
                    'result' => $routes->find($id, $method)?->title() ?? $this->byService($routes, $id, $method),
                    'inherited' => $all !== null && $routes->usable($all->account, $id) ? $all->account->title() : null,
                ];
            }
            $grid[] = ['method' => $method, 'cells' => $cells];
        }

        $current = $this->editing !== '' && $this->editing !== 'new'
            ? $accounts->first(fn (Account $a): bool => $a->public_id === $this->editing)
            : null;

        $closed = $closings->closed();
        $thisMonth = CarbonImmutable::now((string) $settings->get('organization.timezone'))->startOfMonth();
        $closable = [];
        for ($i = 1; $i <= 3; $i++) {
            $m = $thisMonth->subMonths($i);
            if (! in_array($m->toDateString(), array_column($closed, 'month'), true)) {
                $closable[] = $m;
            }
        }

        return view('finance::livewire.settings', [
            'closed' => $closed,
            'closable' => $closable,
            'closers' => $staff->names(array_values(array_filter(array_column($closed, 'closed_by'), fn ($id): bool => is_int($id)))),
            'accounts' => $accounts,
            'sums' => $sums,
            'openings' => $openings,
            'branches' => $names,
            'grid' => $grid,
            'kinds' => AccountKind::choosable(),
            'rules' => ['all' => ['own' => $rules->own(null), 'effective' => $rules->effective(null)]]
                + array_map(fn (int $id): array => ['own' => $rules->own($id), 'effective' => $rules->effective($id)], array_combine(array_keys($names), array_keys($names))),
            'approvalRules' => ['all' => ['own' => $approvals->own(null), 'effective' => $approvals->effective(null)]]
                + array_map(fn (int $id): array => ['own' => $approvals->own($id), 'effective' => $approvals->effective($id)], array_combine(array_keys($names), array_keys($names))),
            'freeChoices' => ApprovalRules::FREE_CHOICES,
            'managerChoices' => ApprovalRules::MANAGER_CHOICES,
            'outCategories' => Category::query()->open()->with('parent')->where('flow', CategoryFlow::Out)->whereNotNull('parent_id')->orderBy('parent_id')->orderBy('position')->get(),
            'heldChoices' => FinanceRules::HELD_CHOICES,
            'receiptChoices' => FinanceRules::RECEIPT_CHOICES,
            'billChoices' => FinanceRules::BILL_CHOICES,
            'budgetChoices' => FinanceRules::BUDGET_CHOICES,
            'orgCurrency' => $this->currency(),
            'categoryTree' => $this->categoryTree(),
            'pendingCount' => Category::query()->whereNotNull('proposed_by')->whereNull('reviewed_at')->whereNull('archived_at')->count(),
            'proposers' => $staff->names(array_values(array_filter(Category::query()->whereNotNull('proposed_by')->whereNull('reviewed_at')->pluck('proposed_by')->all(), fn ($id): bool => is_int($id)))),
            'providers' => AccountKind::tryFrom($this->kind)?->providers() ?? [],
            'current' => $current,
            'currentBalance' => $current !== null ? Money::of($sums[$current->id] ?? 0, $current->currency) : null,
            'archivedCount' => Account::query()->regular()->whereNotNull('archived_at')->count(),
            'locale' => app()->getLocale(),
            'symbol' => trim((string) preg_replace('/[\d\s\x{00a0}\x{202f},.]+/u', ' ', Money::of(0, $current->currency ?? $this->currency())->format(app()->getLocale()))),
            'empty' => ! Account::query()->regular()->exists(),
        ])->title(Translate::text('finance::finance.settings.title'));
    }

    /**
     * En ligne, sans compte choisi : chaque paiement va sur le compte du service qui l'a reçu, s'il y en
     * a un seul par service. On nomme ces comptes plutôt que d'annoncer « À ranger ».
     */
    private function byService(PaymentRoutes $routes, int $branchId, RoutedMethod $method): ?string
    {
        if ($method !== RoutedMethod::Online) {
            return null;
        }
        $names = [];
        foreach (AccountKind::Online->providers() as $provider) {
            $account = $routes->automatic($branchId, $method, $provider);
            if ($account !== null && $account->provider === $provider) {
                $names[] = $account->title();
            }
        }

        return $names === [] ? null : Translate::text('finance::finance.settings.routes.by_service', ['accounts' => implode(', ', $names)]);
    }

    /**
     * Les catégories, par côté (dépenses, entrées) puis par groupe.
     *
     * @return array<string, list<array{group: Category, items: list<Category>}>>
     */
    private function categoryTree(): array
    {
        $all = Category::query()->when(! $this->showArchivedCategories, fn ($q) => $q->whereNull('archived_at'))->orderBy('position')->get();
        $tree = [];
        foreach (CategoryFlow::cases() as $flow) {
            $tree[$flow->value] = [];
            foreach ($all->where('flow', $flow)->whereNull('parent_id') as $group) {
                $tree[$flow->value][] = ['group' => $group, 'items' => array_values($all->where('parent_id', $group->id)->all())];
            }
        }

        return $tree;
    }

    private function currency(): string
    {
        return (string) app(Settings::class)->get('organization.currency');
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
