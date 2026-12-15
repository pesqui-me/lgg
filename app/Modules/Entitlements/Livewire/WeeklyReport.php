<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Entitlements\Actions\CloseBranch;
use App\Modules\Entitlements\Actions\SendWeeklyReports;
use App\Modules\Entitlements\Data\WeekFigures;
use App\Modules\Entitlements\Data\WeekGesture;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Queries\WeeklyFigures;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Data\BranchCard;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Ui\Initials;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Le point de la semaine : ce que sont devenus les abonnements arrivés à leur fin, ce que les
 * clients partis ont répondu, les pauses, et les gestes de l'équipe (jours offerts, blocages,
 * annulations, séances rendues, fermetures). Le gérant voit sa succursale ; la direction, en
 * « Toutes les succursales », voit le total et une ligne par succursale, puis le détail d'une.
 */
#[Layout('layouts::admin')]
final class WeeklyReport extends Component
{
    /** Lignes montrées d'emblée par liste ; « Afficher les autres » montre le reste. */
    public const int SHOWN = 10;

    #[Url(as: 'semaine', except: '')]
    public string $week = '';

    /** Code de la succursale ouverte depuis la vue de toutes les succursales. */
    #[Url(as: 'succursale', except: '')]
    public string $branch = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('entitlements.report'), 403);
    }

    public function render(WeeklyFigures $figures, Branches $branches, BranchContext $context, Clients $clients, StaffDirectory $staff): View
    {
        $locale = app()->getLocale();
        $list = $this->visible($branches, $context);
        $one = $this->opened($list, $context);
        $data = ['branchName' => null, 'all' => false, 'canAll' => ! $context->isSet(), 'period' => '', 'prev' => null, 'next' => null, 'isLast' => true, 'totals' => null, 'table' => [], 'lost' => [], 'why' => null, 'pauses' => [], 'gestures' => []];

        $first = $one ?? ($list[0] ?? null);
        if ($first !== null) {
            $monday = $figures->week($first->id, $this->week);
            $last = $figures->lastWeek($first->id);
            $data['period'] = SendWeeklyReports::period($monday, $monday->addDays(6), $locale);
            $data['prev'] = $monday->gt($last->subWeeks(WeeklyFigures::WEEKS_BACK)) ? $monday->subWeek()->toDateString() : null;
            $data['next'] = $monday->lt($last) ? $monday->addWeek()->toDateString() : null;
            $data['isLast'] = $monday->equalTo($last);

            $weeks = array_map(fn (BranchCard $b): WeekFigures => $figures->for($b->id, $monday), $one === null ? $list : [$one]);
            $names = [];
            foreach ($list as $b) {
                $names[$b->id] = $b->name;
            }
            $data['totals'] = $this->totals($weeks);
            $data['why'] = $this->why($weeks);
            $gestures = array_merge(...array_map(fn (WeekFigures $w): array => $w->gestures, $weeks));
            usort($gestures, fn (WeekGesture $a, WeekGesture $b): int => $b->at->getTimestamp() <=> $a->at->getTimestamp());
            $people = $this->people($one === null ? [] : $weeks, $gestures, $clients);
            $data['gestures'] = $this->gestureRows($gestures, $people, $staff, $one === null ? $names : [], $first->timezone, $locale);

            if ($one === null) {
                $data['all'] = true;
                $data['table'] = array_map(fn (WeekFigures $w): array => [
                    'name' => $names[$w->branchId] ?? '',
                    'href' => route('entitlements.weekly', array_filter(['semaine' => $data['isLast'] ? null : $monday->toDateString(), 'succursale' => collect($list)->firstWhere('id', $w->branchId)?->code])),
                    'due' => $w->due(),
                    'renewed' => $w->renewed(),
                    'rate' => $w->rate(),
                    'lost' => count($w->lost()),
                    'paused' => $w->paused(),
                    'gestures' => count($w->gestures),
                ], $weeks);
            } else {
                $data['branchName'] = $one->name;
                $data['lost'] = $this->lostRows($weeks[0], $people, $locale);
                $data['pauses'] = $this->pauseRows($weeks[0]->pauses, $people, $locale);
            }
        }

        return view('entitlements::livewire.weekly', $data + [
            'empty' => $first === null,
            'allHref' => route('entitlements.weekly', array_filter(['semaine' => $data['isLast'] ? null : $this->week])),
            'weekHref' => fn (?string $day): ?string => $day === null ? null : route('entitlements.weekly', array_filter(['semaine' => $day, 'succursale' => $one?->code])),
        ])->title(Translate::text('entitlements::entitlements.weekly.title'));
    }

    /**
     * Les succursales qu'on peut voir : la courante, ou toutes en vue consolidée.
     *
     * @return list<BranchCard>
     */
    private function visible(Branches $branches, BranchContext $context): array
    {
        $all = $branches->directory();
        if (! $context->isSet()) {
            return $all;
        }

        return array_values(array_filter($all, fn (BranchCard $b): bool => $b->id === $context->id()));
    }

    /**
     * La succursale détaillée : la courante, celle ouverte depuis le total, ou la seule qu'il y
     * ait ; null = le total de toutes.
     *
     * @param  list<BranchCard>  $list
     */
    private function opened(array $list, BranchContext $context): ?BranchCard
    {
        if ($context->isSet() || count($list) === 1) {
            return $list[0] ?? null;
        }
        $code = mb_strtoupper(trim($this->branch));

        return $code === '' ? null : collect($list)->first(fn (BranchCard $b): bool => mb_strtoupper($b->code) === $code);
    }

    /**
     * @param  list<WeekFigures>  $weeks
     * @return array{due: int, renewed: int, rate: int, lost: int, unanswered: int, paused: int, medical: int, gestures: int}
     */
    private function totals(array $weeks): array
    {
        $sum = fn (callable $f): int => array_sum(array_map($f, $weeks));
        $due = $sum(fn (WeekFigures $w): int => $w->due());
        $renewed = $sum(fn (WeekFigures $w): int => $w->renewed());

        return [
            'due' => $due,
            'renewed' => $renewed,
            'rate' => $due === 0 ? 0 : (int) round($renewed / $due * 100),
            'lost' => $due - $renewed,
            'unanswered' => $sum(fn (WeekFigures $w): int => $w->answerCounts()['none']),
            'paused' => $sum(fn (WeekFigures $w): int => $w->paused()),
            'medical' => $sum(fn (WeekFigures $w): int => count(array_unique(array_map(fn (array $p): int => $p['right']->person_id, array_filter($w->pauses, fn (array $p): bool => $p['pause']->medical))))),
            'gestures' => $sum(fn (WeekFigures $w): int => count($w->gestures)),
        ];
    }

    /**
     * Ce qu'ont répondu les clients pas renouvelés, et les motifs de ceux qui partent.
     *
     * @param  list<WeekFigures>  $weeks
     * @return array{answers: list<array{key: string, count: int}>, reasons: list<array{label: string, count: int, width: int}>, lost: int}
     */
    private function why(array $weeks): array
    {
        $answers = ['will_renew' => 0, 'call_back' => 0, 'not_renewing' => 0, 'none' => 0];
        $reasons = [];
        foreach ($weeks as $week) {
            foreach ($week->answerCounts() as $key => $count) {
                $answers[$key] += $count;
            }
            foreach ($week->reasons() as $detail => $count) {
                $reasons[$detail] = ($reasons[$detail] ?? 0) + $count;
            }
        }
        arsort($reasons);
        $max = max([1, ...array_values($reasons)]);

        return [
            'lost' => array_sum($answers),
            'answers' => array_values(array_filter(array_map(fn (string $key, int $count): array => ['key' => $key, 'count' => $count], array_keys($answers), array_values($answers)), fn (array $a): bool => $a['count'] > 0)),
            'reasons' => array_map(fn (string $detail, int $count): array => [
                'label' => RenewalAnswer::NotRenewing->detailLabel($detail),
                'count' => $count,
                'width' => (int) round($count / $max * 100),
            ], array_map(strval(...), array_keys($reasons)), array_values($reasons)),
        ];
    }

    /**
     * Les fiches des clients cités : pas renouvelés et en pause (le détail d'une succursale),
     * gestes.
     *
     * @param  list<WeekFigures>  $weeks
     * @param  list<WeekGesture>  $gestures
     * @return array<int, ClientCard>
     */
    private function people(array $weeks, array $gestures, Clients $clients): array
    {
        $ids = [];
        foreach ($weeks as $week) {
            foreach ($week->lost() as $right) {
                $ids[] = $right->personId;
            }
            foreach ($week->pauses as $p) {
                $ids[] = $p['right']->person_id;
            }
        }
        foreach ($gestures as $g) {
            if ($g->personId !== null) {
                $ids[] = $g->personId;
            }
            if ($g->toPersonId !== null) {
                $ids[] = $g->toPersonId;
            }
        }

        return $clients->findMany(array_values(array_unique($ids)));
    }

    /**
     * @param  array<int, ClientCard>  $people
     * @return list<array<string, mixed>>
     */
    private function lostRows(WeekFigures $week, array $people, string $locale): array
    {
        $rows = [];
        foreach ($week->lost() as $right) {
            $card = $people[$right->personId] ?? null;
            if ($card === null) {
                continue;
            }
            $answer = $week->answers[$right->entitlementId] ?? null;
            $rows[] = [
                'name' => $card->name,
                'initials' => Initials::of($card->name),
                'photo' => $card->photoUrl,
                'client' => route('clients.show', $card->publicId),
                'offer' => $right->offerName,
                'ended' => self::day($right->endsOn, $locale),
                'answer' => $answer?->summary($locale),
                'tone' => match ($answer?->answer) {
                    RenewalAnswer::WillRenew => 'success',
                    RenewalAnswer::CallBack => 'warning',
                    RenewalAnswer::NotRenewing => 'neutral',
                    null => null,
                },
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array{right: Entitlement, pause: EntitlementPause}>  $pauses
     * @param  array<int, ClientCard>  $people
     * @return list<array<string, mixed>>
     */
    private function pauseRows(array $pauses, array $people, string $locale): array
    {
        $rows = [];
        foreach ($pauses as ['right' => $right, 'pause' => $pause]) {
            $card = $people[$right->person_id] ?? null;
            if ($card === null) {
                continue;
            }
            $rows[] = [
                'name' => $card->name,
                'initials' => Initials::of($card->name),
                'photo' => $card->photoUrl,
                'client' => route('clients.show', $card->publicId),
                'dates' => SendWeeklyReports::period($pause->starts_on, $pause->ends_on, $locale),
                'medical' => $pause->medical,
                'reason' => $pause->medical ? null : $pause->reason_code?->label(),
                'offer' => $right->offer_name,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<WeekGesture>  $gestures
     * @param  array<int, ClientCard>  $people
     * @param  array<int, string>  $branches  noms des succursales, en vue de toutes
     * @return list<array<string, mixed>>
     */
    private function gestureRows(array $gestures, array $people, StaffDirectory $staff, array $branches, string $timezone, string $locale): array
    {
        $staffIds = [];
        foreach ($gestures as $g) {
            array_push($staffIds, ...array_filter([$g->by, $g->requestedBy], fn (?int $id): bool => $id !== null));
        }
        $names = $staff->names(array_values(array_unique($staffIds)));
        $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.weekly.gestures.'.$key, $replace);
        $allBranches = app(Branches::class)->names();

        $rows = [];
        foreach ($gestures as $g) {
            $card = $g->personId === null ? null : ($people[$g->personId] ?? null);
            $client = $card === null ? $t('someone') : $card->name;
            $title = match ($g->type) {
                WeekGesture::GIFT => trans_choice('entitlements::entitlements.weekly.gestures.gift', $g->days, ['count' => $g->days, 'client' => $client]),
                WeekGesture::CLOSURE => $t('closure', ['dates' => self::closureDates($g)]),
                WeekGesture::TRANSFER => $g->toPersonId === $g->personId
                    ? $t('transfer_moved', ['client' => $client, 'branch' => $allBranches[$g->toBranchId] ?? ''])
                    : $t('transfer', ['client' => $client, 'to' => $g->toPersonId === null ? $t('someone') : ($people[$g->toPersonId]->name ?? $t('someone'))]),
                default => $t($g->type, ['client' => $client]),
            };
            $by = $g->by === null ? null : ($names[$g->by] ?? null);
            $asked = $g->requestedBy === null ? null : ($names[$g->requestedBy] ?? null);
            $rows[] = [
                'type' => $g->type,
                'icon' => match ($g->type) {
                    WeekGesture::GIFT => 'gift',
                    WeekGesture::BLOCK => 'ban',
                    WeekGesture::CANCEL => 'circle-x',
                    WeekGesture::SESSION => 'undo-2',
                    WeekGesture::TRANSFER => 'arrow-right-left',
                    default => 'calendar-x',
                },
                'title' => $title,
                'client' => $card === null ? null : route('clients.show', $card->publicId),
                'meta' => implode(' · ', array_filter([
                    $g->reason === '' ? null : $g->reason,
                    $g->type === WeekGesture::CLOSURE
                        ? trans_choice('entitlements::entitlements.closures.row_effect', $g->rights, ['count' => $g->rights, 'days' => trans_choice('entitlements::entitlements.closures.days', $g->days, ['count' => $g->days])])
                        : ($g->offer === '' ? null : $g->offer),
                ])),
                'by' => implode(' · ', array_filter([
                    $by === null ? null : $t('by', ['who' => $by]),
                    $asked === null ? null : $t('asked', ['who' => $asked]),
                    self::day($g->at->setTimezone($timezone), $locale),
                ])),
                'branch' => $branches[$g->branchId] ?? null,
            ];
        }

        return $rows;
    }

    private static function closureDates(WeekGesture $g): string
    {
        return $g->from === null || $g->to === null ? '' : CloseBranch::between($g->from, $g->to);
    }

    /** Une date courte, insécable (« jeu. 17 déc. »). */
    private static function day(CarbonImmutable $day, string $locale, string $format = 'ddd D MMM'): string
    {
        return str_replace(' ', "\u{00A0}", $day->settings(['locale' => $locale])->isoFormat($format));
    }
}
