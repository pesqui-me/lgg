<?php

declare(strict_types=1);

namespace App\Modules\Sales\Livewire;

use App\Modules\Identity\Contracts\StaffApprovals;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Identity\Contracts\StationMode;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Sales\Actions\CloseCashSession;
use App\Modules\Sales\Actions\OpenCashSession;
use App\Modules\Sales\Actions\RecordCashOut;
use App\Modules\Sales\Data\CashCount;
use App\Modules\Sales\Data\CashOutInput;
use App\Modules\Sales\Data\OutCategory;
use App\Modules\Sales\Enums\CashGapReason;
use App\Modules\Sales\Enums\CashOutCategory;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Exceptions\SaleRefused;
use App\Modules\Sales\Models\CashClosing;
use App\Modules\Sales\Models\CashSession;
use App\Modules\Sales\Models\SalePayment;
use App\Modules\Sales\Queries\AcceptedMethods;
use App\Modules\Sales\Queries\BranchClock;
use App\Modules\Sales\Queries\BranchCodes;
use App\Modules\Sales\Queries\CashDrawers;
use App\Modules\Sales\Queries\CashReport;
use App\Modules\Sales\Queries\CashRules;
use App\Modules\Sales\Queries\Denominations;
use App\Modules\Sales\Queries\OutCategories;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Money\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Throwable;

/**
 * Ma caisse : la caisse du poste d'accueil (ou la sienne hors poste). On l'ouvre avec le fond trouvé
 * dans le tiroir, on y note les sorties d'argent, puis on la ferme en comptant à l'aveugle : l'attendu
 * n'apparaît qu'après le comptage. On laisse un fond pour la suite et on remet le reste au gérant.
 */
#[Layout('layouts::admin')]
final class CashDrawerPage extends Component
{
    use WithFileUploads;

    /** Le rapport d'une caisse fermée affiché (après la fermeture, ou depuis une notification). */
    #[Url(as: 'fermeture')]
    public string $closingId = '';

    /** day : la caisse ; count : compter ; reveal : comparer, ranger et fermer. */
    public string $step = 'day';

    public bool $otherFloat = false;

    public string $floatText = '';

    public bool $outOpen = false;

    public string $outAmount = '';

    public string $outCategory = 'transport';

    public string $outReason = '';

    public ?TemporaryUploadedFile $outPhoto = null;

    public string $approverId = '';

    public string $approverPin = '';

    public string $approvalError = '';

    /** @var array<string, int> */
    public array $coins = [];

    public bool $byTotal = false;

    public string $typedTotal = '';

    /** Le premier comptage, fixé quand l'attendu est montré : un recomptage le garde au rapport. */
    #[Locked]
    public ?int $firstCount = null;

    public string $gapWhy = '';

    public string $gapNote = '';

    public string $leave = '';

    public string $leaveText = '';

    public string $handedTo = '';

    public bool $handover = true;

    /** @var list<string> */
    public array $checked = [];

    public string $error = '';

    public string $notice = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
    }

    public function openDrawer(OpenCashSession $open, CashDrawers $drawers, CashRules $rules, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $branchId = $context->id();
        $me = $this->actor();
        if ($branchId === null || $me === null) {
            return;
        }
        $station = $drawers->station();
        $proposed = $drawers->lastClosing($branchId, $station, $me)?->left_minor;
        $float = $this->otherFloat || $proposed === null ? $this->minor($this->floatText, $rules->currency()) : $proposed;
        if ($float === null) {
            $this->error = __('sales::sales.errors.drawer_float_invalid');

            return;
        }
        try {
            $open->handle($branchId, $station, $me, $float);
            $this->reset('otherFloat', 'floatText', 'closingId');
            $this->notice = __('sales::sales.drawer.opened_notice', ['amount' => Money::of($float, $rules->currency())->format(app()->getLocale())]);
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    public function differentFloat(): void
    {
        $this->otherFloat = ! $this->otherFloat;
    }

    public function pickFloat(int $minor, CashRules $rules): void
    {
        $this->floatText = $this->major($minor, $rules->currency());
    }

    public function openOut(OutCategories $categories, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->reset('outAmount', 'outReason', 'outPhoto', 'approverId', 'approverPin', 'approvalError', 'error');
        $branchId = $context->id();
        $this->outCategory = $branchId !== null ? $categories->forBranch($branchId)[0]->key : CashOutCategory::Other->value;
        $this->outOpen = true;
    }

    public function closeOut(): void
    {
        $this->outOpen = false;
        $this->reset('outPhoto', 'approverPin', 'approvalError');
    }

    public function pickOutAmount(int $minor, CashRules $rules): void
    {
        $this->outAmount = $this->major($minor, $rules->currency());
    }

    public function pickCategory(string $category, OutCategories $categories, BranchContext $context): void
    {
        $branchId = $context->id();
        if ($branchId !== null && $this->category($categories->forBranch($branchId), $category) !== null) {
            $this->outCategory = $category;
        }
    }

    public function dropPhoto(): void
    {
        $this->outPhoto = null;
    }

    public function saveOut(RecordCashOut $record, CashDrawers $drawers, CashRules $rules, StaffApprovals $approvals, OutCategories $categories, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $this->approvalError = '';
        $session = $this->session($drawers, $context);
        $me = $this->actor();
        if ($session === null || $me === null) {
            $this->error = __('sales::sales.errors.drawer_closed');

            return;
        }
        $this->validate(['outPhoto' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:12288']]);
        $amount = $this->minor($this->outAmount, $session->currency);
        if ($amount === null || $amount <= 0) {
            $this->error = __('sales::sales.errors.drawer_out_amount');

            return;
        }
        $approvedBy = null;
        if ($amount > $rules->outCode($session->branch_id, $session->currency)->amountMinor && ! Gate::allows('sales.cash_out')) {
            $approvedBy = (int) $this->approverId;
            if (! array_key_exists($approvedBy, $approvals->approvers($session->branch_id, 'sales.cash_out'))) {
                $this->approvalError = __('sales::sales.desk.change.pick_manager');

                return;
            }
            try {
                $approvals->approve($approvedBy, $this->approverPin, $session->branch_id, 'sales.cash_out');
            } catch (StationRefused $e) {
                $this->approvalError = $e->getMessage();
                $this->approverPin = '';

                return;
            }
        }
        $photo = $this->outPhoto?->get();
        if ($photo === false) {
            $this->error = __('sales::sales.errors.drawer_photo_invalid');

            return;
        }
        // Une catégorie retirée entre-temps par la direction : la sortie est notée « Autre ».
        $category = $this->category($categories->forBranch($session->branch_id), $this->outCategory);
        try {
            $out = $record->handle($session, new CashOutInput(
                amountMinor: $amount,
                category: $category?->category() ?? CashOutCategory::Other,
                reason: $this->outReason,
                photo: $photo,
                approvedBy: $approvedBy,
                categoryLabel: $category?->isCustom() === true ? $category->name : null,
            ), $me);
            $this->outOpen = false;
            $this->reset('outAmount', 'outReason', 'outPhoto', 'approverId', 'approverPin');
            $this->notice = __('sales::sales.drawer.out_notice', ['amount' => $out->amount()->format(app()->getLocale())]);
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
            $this->approverPin = '';
        }
    }

    public function startCount(CashDrawers $drawers, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        if ($this->session($drawers, $context) === null) {
            return;
        }
        $this->error = '';
        $this->notice = '';
        $this->step = 'count';
    }

    public function backToDay(): void
    {
        $this->step = 'day';
        $this->error = '';
    }

    /**
     * Le comptage est fini : par coupures (envoyées par l'écran), ou le total tapé. L'attendu n'est
     * calculé qu'à partir de là.
     */
    public function reveal(mixed $coins, mixed $typed, CashDrawers $drawers, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $session = $this->session($drawers, $context);
        if ($session === null) {
            return;
        }
        $this->byTotal = ! is_array($coins);
        if ($this->byTotal) {
            $this->typedTotal = is_string($typed) ? mb_substr($typed, 0, 20) : '';
        }
        $counted = $this->counted(is_array($coins) ? $coins : null, $session->currency);
        if ($counted === null) {
            $this->error = __('sales::sales.errors.drawer_count_invalid');

            return;
        }
        $this->firstCount ??= $counted;
        if ($this->leave === '' || (int) $this->leave > $counted) {
            $this->leave = (string) min($session->float_minor, $counted);
        }
        $this->step = 'reveal';
    }

    public function recount(): void
    {
        $this->step = 'count';
        $this->error = '';
    }

    public function pickWhy(string $why): void
    {
        if (CashGapReason::tryFrom($why) !== null) {
            $this->gapWhy = $why;
        }
    }

    public function pickLeave(string $minor): void
    {
        $this->leave = $minor === 'other' ? 'other' : (string) max(0, (int) $minor);
    }

    public function toggleChecked(string $method): void
    {
        if (PaymentMethod::tryFrom($method) === null) {
            return;
        }
        $this->checked = in_array($method, $this->checked, true)
            ? array_values(array_diff($this->checked, [$method]))
            : [...$this->checked, $method];
    }

    public function close(CloseCashSession $close, CashDrawers $drawers, BranchContext $context): void
    {
        abort_unless(Gate::allows('sales.sell'), 403);
        $this->error = '';
        $session = $this->session($drawers, $context);
        $me = $this->actor();
        if ($session === null || $me === null) {
            return;
        }
        $counted = $this->counted($this->byTotal ? null : $this->coins, $session->currency);
        $left = $this->leave === 'other' ? $this->minor($this->leaveText, $session->currency) : (int) $this->leave;
        if ($counted === null || $left === null) {
            $this->error = __('sales::sales.errors.drawer_left_invalid');

            return;
        }
        try {
            $closing = $close->handle($session, new CashCount(
                countedMinor: $counted,
                coins: $this->byTotal ? null : $this->coins,
                leftMinor: $left,
                handedTo: $this->handedTo !== '' ? (int) $this->handedTo : null,
                handover: $this->handover,
                gapReason: CashGapReason::tryFrom($this->gapWhy),
                gapNote: $this->gapNote,
                checked: $this->checked,
                firstCountedMinor: $this->firstCount,
            ), $me);
            $this->reset('step', 'coins', 'byTotal', 'typedTotal', 'firstCount', 'gapWhy', 'gapNote', 'leave', 'leaveText', 'handedTo', 'handover', 'checked', 'notice');
            $this->closingId = $closing->public_id;
        } catch (SaleRefused $e) {
            $this->error = $e->getMessage();
        }
    }

    public function backFromReport(): void
    {
        $this->closingId = '';
    }

    public function render(
        CashDrawers $drawers,
        CashRules $rules,
        CashReport $report,
        BranchContext $context,
        StaffDirectory $staff,
        StaffApprovals $approvals,
        StationMode $stations,
        Branches $branches,
        BranchCodes $codes,
        BranchClock $clock,
        OutCategories $categories,
        AcceptedMethods $accepted,
    ): View {
        $title = Translate::text(Gate::allows('sales.cash_out') ? 'sales::sales.drawer.nav_manager' : 'sales::sales.drawer.title');
        $branchId = $context->id();
        $me = $this->actor();
        $locale = app()->getLocale();
        if ($branchId === null || $me === null) {
            return view('sales::livewire.drawer', ['branchId' => null])->title($title);
        }
        $currency = $rules->currency();
        $manager = Gate::allows('sales.cash_out');
        $base = [
            'manager' => $manager,
            'tills' => $manager ? $this->tills($branchId, $me, $locale, $drawers, $report, $staff, $rules, $clock) : [],
            'branchId' => $branchId,
            'locale' => $locale,
            'currency' => $currency,
            'station' => $stations->current()?->name,
            'branchName' => $branches->names([$branchId])[$branchId] ?? '',
            'me' => $staff->names([$me])[$me] ?? '',
            'remindHour' => $rules->remindHour($branchId),
            'managerName' => $this->managerName($staff, $branchId),
        ];

        $closing = $this->closingId !== '' ? $this->closing($this->closingId, $branchId, $me, $approvals) : null;
        if ($closing !== null) {
            return view('sales::livewire.drawer', [...$base, 'mode' => 'report', 'report' => $report->for($closing, $locale), 'closing' => $closing])->title($title);
        }

        $session = $drawers->open($branchId, $drawers->station(), $me);
        if ($session === null) {
            $last = $drawers->lastClosing($branchId, $drawers->station(), $me);

            return view('sales::livewire.drawer', [
                ...$base,
                'mode' => 'closed',
                'last' => $last,
                'lastBy' => $last !== null ? ($staff->names(array_filter([$last->closed_by]))[$last->closed_by ?? 0] ?? '') : '',
                'lastWhen' => $last !== null ? $report->when($last->created_at, $branchId, $locale) : '',
                'floatChoices' => $this->floatChoices($last?->left_minor, $currency, $locale),
            ])->title($title);
        }

        $session->load(['outs', 'payments.sale']);
        $summary = $drawers->summary($session);
        $outCode = $rules->outCode($branchId, $currency);
        $amount = $this->minor($this->outAmount, $currency) ?? 0;

        $view = [
            ...$base,
            'mode' => 'open',
            'session' => $session,
            'summary' => $summary,
            'opener' => $staff->names([$session->staff_id])[$session->staff_id] ?? '',
            'openedAt' => $report->time($session->created_at, $branchId, $locale),
            'service' => $report->service($session, $locale),
            'outs' => $this->outRows($session, $branchId, $locale, $report, $codes, $staff),
            'outAmounts' => array_map(fn (int $m): array => ['value' => $m, 'label' => Money::of($m, $currency)->format($locale)], $this->scaled([1_000, 2_500, 5_000, 7_500], $currency)),
            'categories' => $categories->forBranch($branchId),
            'outCode' => $outCode,
            'outNeedsCode' => $amount > $outCode->amountMinor && ! Gate::allows('sales.cash_out'),
            'approvers' => $amount > $outCode->amountMinor ? $approvals->approvers($branchId, 'sales.cash_out') : [],
            'outPhotoUrl' => $this->photoPreview(),
            'denominations' => Denominations::for($currency),
            'others' => $this->others($summary->others, $currency, in_array(PaymentMethod::MobileMoney, $accepted->forBranch($branchId), true)),
        ];

        if ($this->step === 'reveal') {
            $counted = $this->counted($this->byTotal ? null : $this->coins, $currency) ?? 0;
            $expected = $summary->expected();
            $gap = Money::of($counted, $currency)->minus($expected);
            $tolerance = $rules->gapTolerance($branchId, $currency);
            $managers = $this->managers($staff, $branchId);
            if ($this->handedTo === '' && $managers !== []) {
                $this->handedTo = (string) array_key_first($managers);
            }
            $left = $this->leave === 'other' ? ($this->minor($this->leaveText, $currency) ?? 0) : (int) $this->leave;
            $view += [
                'counted' => Money::of($counted, $currency),
                'expected' => $expected,
                'gap' => $gap,
                'gapBig' => abs($gap->amountMinor) > $tolerance->amountMinor,
                'tolerance' => $tolerance,
                'reasons' => CashGapReason::cases(),
                'leaveChoices' => $this->leaveChoices($session->float_minor, $counted, $currency, $locale),
                'handed' => Money::of(max(0, $counted - $left), $currency),
                'managers' => $managers,
            ];
        }

        return view('sales::livewire.drawer', $view)->title($title);
    }

    /**
     * Pour le gérant et la direction : les caisses de la salle aujourd'hui, ouvertes (depuis quand,
     * ce qui devrait être dans le tiroir) puis fermées (écart, argent remis), la sienne comprise,
     * sans son attendu tant qu'elle est ouverte (elle se compte à l'aveugle).
     *
     * @return list<array{who: string, open: bool, line: string, amount: string, tone: string, report: string|null}>
     */
    private function tills(int $branchId, int $me, string $locale, CashDrawers $drawers, CashReport $report, StaffDirectory $staff, CashRules $rules, BranchClock $clock): array
    {
        [$from] = $clock->dayRange($clock->today($branchId), $branchId);
        $sessions = CashSession::query()->withoutGlobalScope('branch')
            ->with(['closing', 'outs', 'payments'])
            ->where('branch_id', $branchId)
            ->where(fn ($q) => $q->whereDoesntHave('closing')->orWhereHas('closing', fn ($c) => $c->where('created_at', '>=', $from)))
            ->orderBy('id')
            ->get();
        $names = $staff->names(array_values(array_unique(array_merge(
            $sessions->pluck('staff_id')->all(),
            array_filter($sessions->map(fn (CashSession $s): ?int => $s->closing?->closed_by)->all()),
        ))));
        $open = [];
        $rows = [];
        foreach ($sessions as $session) {
            $closing = $session->closing;
            $who = $names[$closing->closed_by ?? $session->staff_id] ?? ($names[$session->staff_id] ?? '');
            if ($closing === null) {
                $open[] = [
                    'who' => $who,
                    'open' => true,
                    'line' => Translate::text('sales::sales.drawer.till_open', ['when' => $report->when($session->created_at, $branchId, $locale)]),
                    // Sa propre caisse se compte à l'aveugle : l'attendu ne s'affiche pas.
                    'amount' => $session->staff_id === $me ? '' : Translate::text('sales::sales.drawer.till_expected', ['amount' => $drawers->summary($session)->expected()->format($locale)]),
                    'tone' => '',
                    'report' => null,
                ];

                continue;
            }
            $gap = $closing->gap();
            $big = abs($gap->amountMinor) > $rules->gapTolerance($branchId, $closing->currency)->amountMinor;
            $rows[] = [
                'who' => $who,
                'open' => false,
                'line' => Translate::text('sales::sales.drawer.till_closed', ['time' => $report->time($closing->created_at, $branchId, $locale), 'handed' => $closing->handed()->format($locale)]),
                'amount' => $gap->isZero() ? Translate::text('sales::sales.drawer.till_exact') : Translate::text('sales::sales.drawer.till_gap', ['gap' => CashReport::signed($gap, $locale)]),
                'tone' => $gap->isZero() ? 'success' : ($big ? 'danger' : 'warning'),
                'report' => $closing->public_id,
            ];
        }

        // Les caisses encore ouvertes d'abord, puis celles fermées dans la journée.
        return [...$open, ...$rows];
    }

    /**
     * @param  list<OutCategory>  $list
     */
    private function category(array $list, string $key): ?OutCategory
    {
        foreach ($list as $category) {
            if ($category->key === $key) {
                return $category;
            }
        }

        return null;
    }

    /**
     * Ce qui est sorti du tiroir : les sorties de caisse et l'argent rendu à des clients.
     *
     * @return list<array{time: string, title: string, sub: string, amount: Money, photo: string|null, icon: string}>
     */
    private function outRows(CashSession $session, int $branchId, string $locale, CashReport $report, BranchCodes $codes, StaffDirectory $staff): array
    {
        $names = $staff->names(array_values(array_filter($session->outs->pluck('approved_by')->all())));
        $rows = [];
        $at = [];
        foreach ($session->outs as $out) {
            $by = $out->approved_by !== null && $out->approved_by !== $out->created_by ? ' · '.Translate::text('sales::sales.drawer.approved_by', ['name' => $names[$out->approved_by] ?? '']) : '';
            $at[] = $out->created_at->getTimestamp();
            $rows[] = [
                'time' => $report->time($out->created_at, $branchId, $locale),
                'title' => $out->categoryLabel(),
                'sub' => $out->reason.$by,
                'amount' => $out->amount(),
                'photo' => $out->photo_path !== null ? route('drawer.out_photo', ['out' => $out->public_id]) : null,
                'icon' => $out->categoryIcon(),
            ];
        }
        $code = $codes->code($branchId);
        foreach ($session->payments as $payment) {
            /** @var SalePayment $payment */
            if ($payment->method !== PaymentMethod::Cash || ! $payment->amount()->isNegative()) {
                continue;
            }
            $at[] = $payment->created_at->getTimestamp();
            $rows[] = [
                'time' => $report->time($payment->created_at, $branchId, $locale),
                'title' => Translate::text('sales::sales.drawer.refund_out', ['reference' => $payment->sale->reference($code)]),
                'sub' => Translate::text('sales::sales.drawer.refund_sub'),
                'amount' => $payment->amount()->negate(),
                'photo' => null,
                'icon' => 'undo-2',
            ];
        }
        array_multisort($at, SORT_ASC, SORT_NUMERIC, $rows);

        return $rows;
    }

    /**
     * Mobile money et carte toujours montrés (à pointer à la fermeture), les autres s'ils servent.
     *
     * @param  array<string, array{amount: Money, count: int}>  $others
     * @return list<array{method: string, label: string, amount: Money, count: int}>
     */
    private function others(array $others, string $currency, bool $momo): array
    {
        $rows = [];
        foreach (PaymentMethod::desk() as $method) {
            if ($method === PaymentMethod::Cash) {
                continue;
            }
            $seen = $others[$method->value] ?? null;
            // Mobile Money se pointe chaque jour (si la salle le prend) ; les autres moyens n'apparaissent qu'une fois utilisés.
            if ($seen === null && ($method !== PaymentMethod::MobileMoney || ! $momo)) {
                continue;
            }
            $rows[] = [
                'method' => $method->value,
                'label' => $method->label(),
                'amount' => $seen['amount'] ?? Money::zero($currency),
                'count' => $seen['count'] ?? 0,
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{value: int, label: string}>
     */
    private function floatChoices(?int $proposed, string $currency, string $locale): array
    {
        $step = $this->scaled([5_000], $currency)[0];
        $base = $proposed ?? $this->scaled([20_000], $currency)[0];
        $values = array_values(array_unique(array_filter([$base - $step, $base, $base + $step], fn (int $v): bool => $v >= 0)));

        return array_map(fn (int $v): array => ['value' => $v, 'label' => Money::of($v, $currency)->format($locale)], $values);
    }

    /**
     * Le fond à laisser : celui de l'ouverture, ou des montants ronds, jamais plus que le compté.
     *
     * @return list<array{value: string, label: string}>
     */
    private function leaveChoices(int $float, int $counted, string $currency, string $locale): array
    {
        $values = array_values(array_unique([$float, ...$this->scaled([10_000, 20_000, 25_000], $currency)]));
        sort($values);
        $values = array_values(array_filter($values, fn (int $v): bool => $v <= $counted));

        return array_map(fn (int $v): array => ['value' => (string) $v, 'label' => Money::of($v, $currency)->format($locale)], $values);
    }

    /**
     * Des montants en francs CFA, adaptés à une devise à centimes.
     *
     * @param  list<int>  $majors
     * @return list<int>
     */
    private function scaled(array $majors, string $currency): array
    {
        $digits = Money::zero($currency)->currency->minorDigits;

        return array_map(fn (int $m): int => $digits === 0 ? $m : intdiv($m, 100) * 10 ** $digits, $majors);
    }

    /**
     * @return array<int, string>
     */
    private function managers(StaffDirectory $staff, int $branchId): array
    {
        return $staff->names($staff->activeIdsWithRole(Role::Manager, $branchId));
    }

    private function managerName(StaffDirectory $staff, int $branchId): string
    {
        $names = $this->managers($staff, $branchId);

        return $names === [] ? '' : (string) reset($names);
    }

    /**
     * Le compté : par coupures, ou (null) le total tapé.
     *
     * @param  array<mixed>|null  $coins
     */
    private function counted(?array $coins, string $currency): ?int
    {
        if ($coins === null) {
            return $this->minor($this->typedTotal, $currency);
        }
        $clean = [];
        foreach ($coins as $key => $n) {
            $value = filter_var($n, FILTER_VALIDATE_INT);
            if ($value === false) {
                return null;
            }
            $clean[(string) $key] = $value;
        }
        $total = Denominations::total($currency, $clean);
        if ($total !== null) {
            $this->coins = $clean;
        }

        return $total;
    }

    /** Un montant tapé (« 20 000 », « 20000 ») en unités mineures ; null s'il ne se lit pas. */
    private function minor(string $text, string $currency): ?int
    {
        $clean = str_replace([' ', "\u{00A0}", "\u{202F}"], '', trim($text));
        if ($clean === '' || preg_match('/^\d+([.,]\d{1,2})?$/', $clean) !== 1) {
            return null;
        }
        try {
            return Money::fromDecimal(str_replace(',', '.', $clean), $currency)->amountMinor;
        } catch (Throwable) {
            return null;
        }
    }

    private function major(int $minor, string $currency): string
    {
        return Money::of($minor, $currency)->toDecimalString();
    }

    private function photoPreview(): ?string
    {
        try {
            return $this->outPhoto?->temporaryUrl();
        } catch (Throwable) {
            return null;
        }
    }

    private function session(CashDrawers $drawers, BranchContext $context): ?CashSession
    {
        $branchId = $context->id();
        $me = $this->actor();

        return $branchId === null || $me === null ? null : $drawers->open($branchId, $drawers->station(), $me);
    }

    /** Un rapport : à la personne qui a fermé ou ouvert, et à ceux qui accordent les sorties. */
    private function closing(string $publicId, int $branchId, int $me, StaffApprovals $approvals): ?CashClosing
    {
        $closing = CashClosing::query()->withoutGlobalScope('branch')->with('session')->where('public_id', $publicId)->where('branch_id', $branchId)->first();
        if ($closing === null) {
            return null;
        }
        $mine = $closing->closed_by === $me || $closing->session->staff_id === $me;

        return $mine || $approvals->allows($me, $branchId, 'sales.cash_out') ? $closing : null;
    }

    private function actor(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
