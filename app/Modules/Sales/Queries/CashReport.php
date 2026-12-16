<?php

declare(strict_types=1);

namespace App\Modules\Sales\Queries;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\CashClosing;
use App\Modules\Sales\Models\CashSession;
use App\Support\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Le rapport d'une caisse fermée, à l'écran et imprimé : le fond, les espèces reçues et rendues,
 * les sorties, l'attendu, le compté, l'écart et son explication, le fond laissé, l'argent remis et
 * les moyens hors espèces pointés.
 */
final readonly class CashReport
{
    public function __construct(
        private CashDrawers $drawers,
        private BranchClock $clock,
        private StaffDirectory $staff,
        private CashRules $rules,
    ) {}

    /** Matin, après-midi ou soir, selon l'heure d'ouverture dans la salle. */
    public function service(CashSession $session, string $locale): string
    {
        $hour = $this->clock->local($session->created_at, $session->branch_id)->hour;
        $key = $hour < 12 ? 'morning' : ($hour < 17 ? 'afternoon' : 'evening');

        return __('sales::sales.drawer.service.'.$key, [], $locale);
    }

    /** « aujourd'hui à 7 h 02 », « hier à 21 h 58 », sinon la date et l'heure. */
    public function when(CarbonImmutable $moment, int $branchId, string $locale): string
    {
        $local = $this->clock->local($moment, $branchId)->settings(['locale' => $locale]);
        $today = $this->clock->today($branchId);
        $time = $local->isoFormat('LT');

        return match ($local->toDateString()) {
            $today => __('sales::sales.drawer.today_at', ['time' => $time], $locale),
            CarbonImmutable::parse($today)->subDay()->toDateString() => __('sales::sales.drawer.yesterday_at', ['time' => $time], $locale),
            default => $local->isoFormat('ddd D MMM, LT'),
        };
    }

    /** Un écart signé, lisible : « + 1 500 F CFA », « − 1 000 F CFA », « 0 F CFA ». */
    public static function signed(Money $gap, string $locale): string
    {
        return match (true) {
            $gap->isPositive() => '+ '.$gap->format($locale),
            $gap->isNegative() => '− '.$gap->negate()->format($locale),
            default => $gap->format($locale),
        };
    }

    public function time(CarbonImmutable $moment, int $branchId, string $locale): string
    {
        return $this->clock->local($moment, $branchId)->settings(['locale' => $locale])->isoFormat('LT');
    }

    /**
     * @return array{
     *     title: string, sub: string, day: string,
     *     rows: list<array{label: string, value: string, strong: bool, tone: string, rule: bool}>,
     *     gap: int, gapLine: string, nextLine: string
     * }
     */
    public function for(CashClosing $closing, string $locale): array
    {
        $session = $closing->session;
        $summary = $this->drawers->summary($session);
        $t = fn (string $key, array $replace = []): string => __('sales::sales.drawer.report.'.$key, $replace, $locale);
        $f = fn ($money): string => $money->format($locale);
        $names = $this->staff->names(array_values(array_filter([$session->staff_id, $closing->closed_by, $closing->handed_to])));
        $closer = $names[$closing->closed_by ?? 0] ?? ($names[$session->staff_id] ?? '');
        $gap = $closing->gap();
        $big = abs($gap->amountMinor) > $this->rules->gapTolerance($closing->branch_id, $closing->currency)->amountMinor;
        $tone = $gap->isZero() ? 'success' : ($big ? 'danger' : 'warning');

        $rows = [
            ['label' => $t('float'), 'value' => $f($session->float()), 'strong' => false, 'tone' => '', 'rule' => false],
            ['label' => $t('cash_in'), 'value' => $f($summary->cashIn), 'strong' => false, 'tone' => '', 'rule' => false],
            ['label' => $t('cash_back'), 'value' => ($summary->cashBack->isZero() ? '' : '− ').$f($summary->cashBack), 'strong' => false, 'tone' => '', 'rule' => false],
            ['label' => $t('outs'), 'value' => ($summary->outs->isZero() ? '' : '− ').$f($summary->outs), 'strong' => false, 'tone' => '', 'rule' => false],
            ['label' => $t('expected'), 'value' => $f($closing->expected()), 'strong' => true, 'tone' => '', 'rule' => true],
            ['label' => $t('counted'), 'value' => $f($closing->counted()), 'strong' => true, 'tone' => '', 'rule' => false],
            ...($closing->first_counted_minor !== null ? [[
                'label' => $t('first_count'), 'value' => $f(Money::of($closing->first_counted_minor, $closing->currency)), 'strong' => false, 'tone' => 'muted', 'rule' => false,
            ]] : []),
            ['label' => $t('gap'), 'value' => self::signed($gap, $locale), 'strong' => true, 'tone' => $tone, 'rule' => false],
            ['label' => $closing->handover ? $t('left_next') : $t('left_tomorrow'), 'value' => $f($closing->left()), 'strong' => false, 'tone' => '', 'rule' => true],
        ];
        if ($closing->handed_minor > 0) {
            $rows[] = [
                'label' => $closing->handed_to !== null ? $t('handed_to', ['name' => $names[$closing->handed_to] ?? '']) : $t('handed_safe'),
                'value' => $f($closing->handed()), 'strong' => false, 'tone' => '', 'rule' => false,
            ];
        }
        foreach ($summary->others as $method => $other) {
            $checked = in_array($method, $closing->checked ?? [], true);
            $rows[] = [
                'label' => PaymentMethod::from($method)->label(),
                'value' => $f($other['amount']).' · '.($checked ? $t('checked') : $t('not_checked')),
                'strong' => false, 'tone' => $checked ? '' : 'muted', 'rule' => false,
            ];
        }

        $gapLine = '';
        if (! $gap->isZero() && $closing->gap_reason !== null) {
            $why = $closing->gap_reason->label($locale).($closing->gap_note !== null ? ' · '.$closing->gap_note : '');
            $gapLine = $t('gap_explained', ['why' => $why]);
        } elseif (! $gap->isZero()) {
            $gapLine = $t('gap_small');
        }

        return [
            'title' => $t('title', ['time' => $this->time($closing->created_at, $closing->branch_id, $locale)]),
            'sub' => $this->service($session, $locale).' · '.$closer,
            'day' => $this->clock->local($closing->created_at, $closing->branch_id)->settings(['locale' => $locale])->isoFormat('dddd D MMMM YYYY'),
            'rows' => $rows,
            'gap' => $gap->amountMinor,
            'gapLine' => $gapLine,
            'nextLine' => $closing->handover ? $t('next_handover', ['amount' => $f($closing->left())]) : $t('next_tomorrow', ['amount' => $f($closing->left())]),
        ];
    }
}
