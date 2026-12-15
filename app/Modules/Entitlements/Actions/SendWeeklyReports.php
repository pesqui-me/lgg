<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Actions;

use App\Modules\Entitlements\Data\WeekFigures;
use App\Modules\Entitlements\Events\WeeklyReportReady;
use App\Modules\Entitlements\Models\EntitlementWeeklyReport;
use App\Modules\Entitlements\Queries\WeeklyFigures;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\BranchCard;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Le point du lundi (tâche planifiée, toutes les 15 minutes) : à partir du lundi 8 h, heure de
 * chaque succursale, le résumé de la semaine qui vient de finir part une fois au gérant et à la
 * direction (règles de notification). Un serveur arrêté le lundi rattrape le mardi ; une semaine
 * sans rien à dire ne dérange personne.
 */
final readonly class SendWeeklyReports
{
    public const int HOUR = 8;

    public function __construct(
        private Branches $branches,
        private WeeklyFigures $figures,
        private Settings $settings,
    ) {}

    /** Nombre de points envoyés, toutes succursales. */
    public function handle(): int
    {
        $sent = 0;
        foreach ($this->branches->activeIds() as $branchId) {
            $sent += $this->branch($branchId) ? 1 : 0;
        }

        return $sent;
    }

    public function branch(int $branchId): bool
    {
        $local = CarbonImmutable::now($this->branches->timezone($branchId) ?? (string) config('app.timezone'));
        if (! ($local->isMonday() && $local->hour >= self::HOUR) && ! $local->isTuesday()) {
            return false;
        }
        $monday = $this->figures->lastWeek($branchId);

        try {
            $report = EntitlementWeeklyReport::query()->create(['branch_id' => $branchId, 'week_starts_on' => $monday->toDateString()]);
        } catch (UniqueConstraintViolationException) {
            return false; // déjà fait par un autre passage
        }

        $week = $this->figures->for($branchId, $monday);
        if ($week->isQuiet()) {
            return false;
        }

        $locale = (string) $this->settings->get('organization.locale', $branchId);
        $card = collect($this->branches->directory())->firstWhere('id', $branchId);

        WeeklyReportReady::dispatch(
            $branchId,
            $card instanceof BranchCard ? $card->name : '',
            self::period($week->from, $week->to, $locale),
            self::summary($week, $locale),
            $week->due(),
            count($week->lost()),
            route('entitlements.weekly', array_filter(['semaine' => $monday->toDateString(), 'succursale' => $card instanceof BranchCard ? $card->code : null]), false),
        );
        $report->forceFill(['notified' => true])->save();

        return true;
    }

    /** « du 7 au 13 déc. », « du 30 nov. au 6 déc. », « du 28 déc. 2026 au 3 janv. 2027 ». */
    public static function period(CarbonImmutable $from, CarbonImmutable $to, string $locale): string
    {
        $format = fn (CarbonImmutable $day, string $pattern): string => str_replace(' ', "\u{00A0}", $day->settings(['locale' => $locale])->isoFormat($pattern));
        [$start, $end] = match (true) {
            $from->year !== $to->year => [$format($from, 'D MMM YYYY'), $format($to, 'D MMM YYYY')],
            $from->month !== $to->month => [$format($from, 'D MMM'), $format($to, 'D MMM')],
            default => [$format($from, 'D'), $format($to, 'D MMM')],
        };

        return Translate::text('entitlements::entitlements.weekly.period', ['from' => $start, 'to' => $end], $locale);
    }

    /** « 18 renouvelés sur 25 (72 %), 7 pas renouvelés, 4 clients en pause, 3 gestes de l'équipe. » */
    public static function summary(WeekFigures $week, string $locale): string
    {
        $choice = fn (string $key, int $count, array $replace = []): string => trans_choice('entitlements::entitlements.weekly.summary.'.$key, $count, ['count' => $count, ...$replace], $locale);
        $lost = count($week->lost());
        $parts = [
            $week->due() === 0
                ? Translate::text('entitlements::entitlements.weekly.summary.no_end', [], $locale)
                : $choice('renewed', $week->renewed(), ['due' => $week->due(), 'rate' => $week->rate()]),
            $lost > 0 ? $choice('lost', $lost) : null,
            $week->paused() > 0 ? $choice('paused', $week->paused()) : null,
            $week->gestures !== [] ? $choice('gestures', count($week->gestures)) : null,
        ];
        $text = implode(', ', array_filter($parts, fn (?string $p): bool => $p !== null && $p !== ''));

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1).Translate::text('entitlements::entitlements.weekly.summary.end', [], $locale);
    }
}
