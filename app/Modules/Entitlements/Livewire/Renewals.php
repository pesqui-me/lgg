<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Livewire;

use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientCard;
use App\Modules\Entitlements\Actions\ClearRenewalAnswer;
use App\Modules\Entitlements\Actions\RecordRenewalAnswer;
use App\Modules\Entitlements\Actions\ResumeEntitlement;
use App\Modules\Entitlements\Data\FollowUp;
use App\Modules\Entitlements\Enums\ReminderStatus;
use App\Modules\Entitlements\Enums\RenewalAnswer;
use App\Modules\Entitlements\Exceptions\EntitlementRefused;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Entitlements\Models\EntitlementReminder;
use App\Modules\Entitlements\Models\RenewalResponse;
use App\Modules\Entitlements\Queries\FollowUpMessage;
use App\Modules\Entitlements\Queries\FollowUps;
use App\Modules\Entitlements\Queries\RecentVisits;
use App\Modules\Entitlements\Queries\ReminderLog;
use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Access\GuestVisits;
use App\Support\Branches\BranchContext;
use App\Support\I18n\Translate;
use App\Support\Ui\Initials;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Relances : qui contacter aujourd'hui, et ce qu'il a répondu. Quatre listes : les abonnements qui
 * finissent (ou viennent de finir), les pauses (demandes à traiter, clients en pause), les carnets
 * presque finis et les réponses notées. Chaque ligne a son message WhatsApp déjà écrit et
 * « Sa réponse » en deux touches ; une réponse notée sort le client de la liste jusqu'au jour
 * prévu. Ceux qui ont déjà payé la suite n'apparaissent pas.
 */
#[Layout('layouts::admin')]
final class Renewals extends Component
{
    public const array TABS = ['fin', 'pauses', 'carnets', 'absents', 'invites', 'notees'];

    #[Url(as: 'liste', except: 'fin')]
    public string $tab = 'fin';

    /** La ligne dont le message WhatsApp est ouvert, et ce message. */
    #[Locked]
    public ?string $writing = null;

    #[Locked]
    public string $message = '';

    /** Le lien wa.me du message ; null sans numéro international (le message se copie). */
    #[Locked]
    public ?string $waLink = null;

    /** La ligne dont « Sa réponse » est ouverte d'emblée (après « Modifier »). */
    #[Locked]
    public ?string $answering = null;

    /**
     * Les clients dont la demande de pause s'affiche depuis l'ouverture de l'onglet.
     *
     * @var list<int>
     */
    #[Locked]
    public array $shownRequests = [];

    public string $notice = '';

    public string $error = '';

    public function mount(): void
    {
        abort_unless(Gate::allows('entitlements.view'), 403);

        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'fin';
        }
    }

    public function show(string $tab): void
    {
        if (in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
        $this->reset('writing', 'message', 'waLink', 'answering', 'notice', 'error', 'shownRequests');
    }

    /** Ouvre (ou ferme) le message WhatsApp de la ligne, avec le lien « Mon abonnement » si possible. */
    public function whatsApp(string $id, FollowUpMessage $messages, Clients $clients): void
    {
        $this->reset('notice', 'error');
        if ($this->writing === $id) {
            $this->reset('writing', 'message', 'waLink');

            return;
        }
        $right = $this->right($id);
        $this->message = $messages->for($right, app()->getLocale());
        $this->waLink = $clients->whatsApp($right->person_id, $this->message);
        $this->writing = $id;
    }

    /**
     * « Sa réponse » : va renouveler (quand), à rappeler (le jour, en Y-m-d), ne renouvelle pas (pourquoi).
     */
    public function answer(string $id, string $answer, string $detail, RecordRenewalAnswer $record, Clients $clients): void
    {
        abort_unless(Gate::allows('entitlements.follow_up'), 403);
        $this->reset('notice', 'error');
        $right = $this->right($id);
        $kind = RenewalAnswer::tryFrom($answer);

        try {
            if ($kind === null) {
                throw EntitlementRefused::because('answer_detail');
            }
            $callOn = $kind === RenewalAnswer::CallBack && preg_match('/^\d{4}-\d{2}-\d{2}$/', $detail) === 1
                ? CarbonImmutable::parse($detail, (string) config('app.timezone'))
                : null;
            $response = $record->handle($right, $kind, $kind === RenewalAnswer::CallBack ? null : $detail, $callOn, $this->actorId());
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }

        $name = $this->firstName($clients->findById($right->person_id));
        $locale = app()->getLocale();
        $this->notice = match ($response->answer) {
            RenewalAnswer::CallBack => Translate::text('entitlements::entitlements.renewals.noted.call_back', [
                'name' => $name,
                'date' => self::day($response->follow_up_on ?? CarbonImmutable::now(), $locale),
            ]),
            default => Translate::text('entitlements::entitlements.renewals.noted.'.$response->answer->value, [
                'name' => $name,
                'detail' => RenewalResponse::inline($response->answer->detailLabel((string) $response->detail), $locale),
            ]),
        };
        $this->reset('writing', 'message', 'waLink', 'answering');
    }

    /** « Modifier » : la réponse est retirée et « Sa réponse » se rouvre sur la ligne. */
    public function change(string $id, ClearRenewalAnswer $clear, Clients $clients): void
    {
        abort_unless(Gate::allows('entitlements.follow_up'), 403);
        $this->reset('notice', 'error', 'writing', 'message', 'waLink');
        $right = $this->right($id);
        $clear->handle($right, $this->actorId());

        $this->tab = $right->kind === OfferKind::Pass ? 'carnets' : 'fin';
        $this->answering = $id;
        $this->notice = Translate::text('entitlements::entitlements.renewals.cleared', ['name' => $this->firstName($clients->findById($right->person_id))]);
    }

    /** Le client revient plus tôt : la pause s'arrête hier (ou, pas commencée, est retirée). */
    public function resume(string $id, ResumeEntitlement $resume, FollowUps $followUps, Clients $clients): void
    {
        abort_unless(Gate::allows('entitlements.pause'), 403);
        $this->reset('notice', 'error');
        $right = $this->right($id);
        $today = $followUps->today($right->branch_id);
        $pause = $right->pauses->sortBy('starts_on')->first(fn ($p): bool => $p->ends_on->gte($today));
        $started = $pause !== null && $pause->starts_on->lt($today);

        try {
            $resume->handle($right, $this->actorId());
        } catch (EntitlementRefused $e) {
            $this->error = $e->getMessage();

            return;
        }

        $right->unsetRelation('pauses');
        $ends = $right->endsOn();
        $this->notice = Translate::text('entitlements::entitlements.renewals.'.($started ? 'resumed' : 'pause_cancelled'), [
            'name' => $this->firstName($clients->findById($right->person_id)),
            'date' => $ends === null ? '' : self::day($ends, app()->getLocale()),
        ]);
    }

    /** Une demande de pause traitée dans la liste : les compteurs se mettent à jour. */
    #[On('pause-request-answered')]
    public function pauseAnswered(): void {}

    public function render(FollowUps $followUps, Clients $clients, BranchContext $context, Branches $branches, RecentVisits $visits, StaffDirectory $staff, ReminderLog $log): View
    {
        $branchId = $context->id();
        $locale = app()->getLocale();
        $data = ['tabs' => [], 'rows' => [], 'requests' => [], 'paused' => [], 'answered' => [], 'guests' => [], 'month' => null, 'auto' => null, 'callDays' => [], 'callMax' => ''];

        if ($branchId !== null) {
            $today = $followUps->today($branchId);
            $ending = $followUps->ending($branchId);
            $passes = $followUps->passes($branchId);
            $answered = $followUps->answered($branchId);
            $requests = $followUps->pauseRequesters($branchId);
            $absent = $followUps->absent($branchId);

            $data['tabs'] = [
                'fin' => ['count' => count($ending), 'alert' => true],
                'pauses' => ['count' => count($requests), 'alert' => true],
                'carnets' => ['count' => count($passes), 'alert' => true],
                'absents' => ['count' => count($absent), 'alert' => false],
            ];
            // Les invités venus avec un membre (module Accès) : à relancer tant qu'ils n'ont rien pris.
            $guests = app()->bound(GuestVisits::class) ? $this->guestRows(app(GuestVisits::class)->recent($branchId), $clients, $branchId, $locale) : null;
            if ($guests !== null) {
                $data['tabs']['invites'] = ['count' => count($guests), 'alert' => true];
                $data['guests'] = $guests;
            }
            $data['tabs']['notees'] = ['count' => $answered->count(), 'alert' => false];
            if (! isset($data['tabs'][$this->tab])) {
                $this->tab = 'fin';
            }

            if ($this->tab === 'pauses') {
                // Une demande traitée reste affichée, avec le lien WhatsApp pour prévenir le client.
                $this->shownRequests = array_values(array_unique([...$this->shownRequests, ...$requests]));
                $data['requests'] = $this->shownRequests;
                $data['paused'] = $this->pausedRows($followUps->paused($branchId), $clients, $log, $today, $locale);
            } elseif ($this->tab === 'notees') {
                $data['answered'] = $this->answeredRows($answered, $followUps, $clients, $staff, $today, $locale);
            } else {
                $data['rows'] = $this->followUpRows(match ($this->tab) {
                    'carnets' => $passes,
                    'absents' => $absent,
                    default => $ending,
                }, $clients, $visits, $log, $branchId, $today, $locale);
            }

            $data['month'] = $this->month($followUps->month($branchId), $branches->names([$branchId])[$branchId] ?? '', $locale);
            // Ce que les rappels automatiques ont fait seuls cette semaine.
            $data['auto'] = $log->week($branchId);
            $data['callDays'] = self::callDays($today, $locale);
            $data['callMax'] = $today->addDays(RecordRenewalAnswer::CALL_BACK_MAX_DAYS)->toDateString();
        }

        return view('entitlements::livewire.renewals', $data + [
            'canAnswer' => Gate::allows('entitlements.follow_up'),
            'canResume' => Gate::allows('entitlements.pause'),
            'canRules' => Gate::allows('entitlements.manage_rules'),
            'canReport' => Gate::allows('entitlements.report'),
            'answers' => RenewalAnswer::cases(),
        ])->title(Translate::text('entitlements::entitlements.renewals.title'));
    }

    /**
     * Les invités récents sans abonnement ni carnet : qui, venu quand et avec qui.
     *
     * @param  list<array{guest: int, member: int, at: CarbonImmutable}>  $visits
     * @return list<array{id: int, name: string, code: string, initials: string, photo: string|null, client: string, tel: string|null, phone: string|null, came: string, sell: string|null}>
     */
    private function guestRows(array $visits, Clients $clients, int $branchId, string $locale): array
    {
        if ($visits === []) {
            return [];
        }
        $guestIds = array_values(array_unique(array_map(fn (array $v): int => $v['guest'], $visits)));
        $taken = Entitlement::query()->withoutGlobalScope('branch')->whereIn('person_id', $guestIds)->whereNull('cancelled_at')
            ->pluck('person_id')->map(fn (mixed $id): int => (int) $id)->all();
        $cards = $clients->findMany(array_values(array_unique([...$guestIds, ...array_map(fn (array $v): int => $v['member'], $visits)])));
        $timezone = app(Branches::class)->timezone($branchId) ?? (string) config('app.timezone');
        $canSell = Gate::allows('sales.sell') && Route::has('sales.create');
        $rows = [];
        foreach ($visits as $v) {
            $card = $cards[$v['guest']] ?? null;
            if ($card === null || in_array($v['guest'], $taken, true)) {
                continue;
            }
            $rows[] = [
                'id' => $card->id,
                'name' => $card->name,
                'code' => $card->code,
                'initials' => Initials::of($card->name),
                'photo' => $card->photoUrl,
                'client' => route('clients.show', $card->publicId),
                'tel' => $card->phone === null ? null : 'tel:'.preg_replace('/[^\d+]/', '', $card->phone),
                'phone' => $card->phone,
                'came' => Translate::text('entitlements::entitlements.renewals.guest_came', [
                    'date' => $v['at']->setTimezone($timezone)->settings(['locale' => $locale])->isoFormat('dddd D MMMM'),
                    'member' => $cards[$v['member']]->name ?? '',
                ]),
                'sell' => $canSell ? route('sales.create', ['client' => $card->code]) : null,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<FollowUp>  $followUps
     * @return list<array<string, mixed>>
     */
    private function followUpRows(array $followUps, Clients $clients, RecentVisits $visits, ReminderLog $log, int $branchId, CarbonImmutable $today, string $locale): array
    {
        $personIds = array_values(array_unique(array_map(fn (FollowUp $f): int => $f->personId, $followUps)));
        $cards = $clients->findMany($personIds);
        $sent = $log->latest(array_map(fn (FollowUp $f): int => $f->entitlementId, $followUps));
        $came = $visits->for($personIds, $branchId);
        $canSell = Gate::allows('sales.sell') && Route::has('sales.create');
        $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.renewals.'.$key, $replace);

        $rows = [];
        foreach ($followUps as $f) {
            $card = $cards[$f->personId] ?? null;
            if ($card === null) {
                continue;
            }
            $v = $came[$f->personId] ?? ['recent' => 0, 'before' => 0, 'last' => null];
            [$end, $tone, $sub] = $this->endLine($f, $locale);

            $rows[] = [
                'id' => $f->publicId,
                'name' => $card->name,
                'first' => $this->firstName($card),
                'code' => $card->code,
                'initials' => Initials::of($card->name),
                'photo' => $card->photoUrl,
                'client' => route('clients.show', $card->publicId),
                'offer' => $f->offerName,
                'end' => $end,
                'tone' => $tone,
                'sub' => $sub,
                'visits' => match (true) {
                    $v['recent'] > 0 => trans_choice('entitlements::entitlements.renewals.visits', $v['recent'], ['count' => $v['recent']]),
                    $v['last'] !== null => $t('last_visit', ['date' => self::day($v['last'], $locale, 'D MMM')]),
                    default => $t('no_visit'),
                },
                'less' => RecentVisits::comesLess($v['recent'], $v['before']),
                'due' => $f->due === null ? null : $this->dueLine($f->due, $today, $locale),
                'auto' => $this->autoLine($sent->get($f->entitlementId), $today, $locale),
                'phone' => $card->phone,
                'tel' => $card->phone === null ? null : 'tel:'.preg_replace('/[^\d+]/', '', $card->phone),
                'renew' => $canSell ? route('sales.create', ['client' => $card->code, 'offre' => $f->offerCode]) : null,
            ];
        }

        return $rows;
    }

    /**
     * La fin de la ligne : ce qui presse (« Finit dans 3 jours », « 2 séances restantes »), son ton
     * (danger, warning, ink) et la date en dessous.
     *
     * @return array{0: string, 1: string, 2: string|null}
     */
    private function endLine(FollowUp $f, string $locale): array
    {
        $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.renewals.'.$key, $replace);
        $days = $f->daysLeft;
        $date = $f->endsOn === null ? null : self::day($f->endsOn, $locale);
        $when = match (true) {
            $days === null => null,
            $days === 0 => $t('ends_today'),
            $days === 1 => $t('ends_tomorrow'),
            $days > 1 => trans_choice('entitlements::entitlements.renewals.ends_in', $days, ['count' => $days]),
            default => trans_choice('entitlements::entitlements.renewals.ended_ago', -$days, ['count' => -$days]),
        };
        $whenTone = match (true) {
            $days === null => 'ink',
            $days < 0 => 'danger',
            $days <= 2 => 'warning',
            default => 'ink',
        };

        if ($f->kind !== OfferKind::Pass) {
            return [(string) $when, $whenTone, $days === 0 ? null : $date];
        }

        $left = (int) $f->sessionsLeft;
        $sessions = $left === 0 ? $t('pass_empty') : trans_choice('entitlements::entitlements.renewals.sessions_left', $left, ['count' => $left]);
        $tone = $left <= 1 ? 'danger' : ($left <= FollowUps::FEW_SESSIONS ? 'warning' : $whenTone);
        $sub = match (true) {
            $days === null || $date === null => null,
            $days > FollowUps::WINDOW => $t('pass_until', ['date' => $date]),
            default => RenewalResponse::inline((string) $when, $locale).' ('.$date.')',
        };

        return [$sessions, $tone, $sub];
    }

    /** « À rappeler aujourd'hui », ou la réponse notée qui revient ce jour. */
    /**
     * Le dernier rappel automatique : « E-mail de rappel parti hier », ou ce qui reste à faire à
     * la main (pas d'e-mail, envoi raté).
     *
     * @return array{text: string, warn: bool}|null
     */
    private function autoLine(?EntitlementReminder $reminder, CarbonImmutable $today, string $locale): ?array
    {
        if ($reminder === null) {
            return null;
        }
        $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.renewals.auto.'.$key, $replace);
        $day = ($reminder->sent_at ?? $reminder->created_at)->setTimezone($today->getTimezone())->startOfDay();

        return match ($reminder->status) {
            ReminderStatus::NoEmail => ['text' => $t('no_email'), 'warn' => true],
            ReminderStatus::Failed => ['text' => $t('failed'), 'warn' => true],
            ReminderStatus::Queued => ['text' => $t('queued'), 'warn' => false],
            default => ['text' => match ((int) $day->diffInDays($today)) {
                0 => $t('sent_today'),
                1 => $t('sent_yesterday'),
                default => $t('sent_on', ['date' => self::day($day, $locale, 'ddd D MMM')]),
            }, 'warn' => false],
        };
    }

    private function dueLine(RenewalResponse $due, CarbonImmutable $today, string $locale): string
    {
        if ($due->answer === RenewalAnswer::CallBack) {
            return $due->follow_up_on !== null && $due->follow_up_on->lt($today)
                ? Translate::text('entitlements::entitlements.renewals.due_call_late', ['date' => self::day($due->follow_up_on, $locale, 'D MMM')])
                : Translate::text('entitlements::entitlements.renewals.due_call');
        }

        return Translate::text('entitlements::entitlements.renewals.due_said', [
            'date' => self::day($due->created_at, $locale, 'D MMM'),
            'answer' => $due->summary($locale),
        ]);
    }

    /**
     * @param  list<array{right: Entitlement, pause: EntitlementPause}>  $paused
     * @return list<array<string, mixed>>
     */
    private function pausedRows(array $paused, Clients $clients, ReminderLog $log, CarbonImmutable $today, string $locale): array
    {
        $cards = $clients->findMany(array_values(array_unique(array_map(fn (array $p): int => $p['right']->person_id, $paused))));
        $sent = $log->latest(array_map(fn (array $p): int => $p['right']->id, $paused));
        $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.renewals.'.$key, $replace);

        $rows = [];
        foreach ($paused as ['right' => $right, 'pause' => $pause]) {
            $card = $cards[$right->person_id] ?? null;
            if ($card === null) {
                continue;
            }
            $started = $pause->starts_on->lte($today);
            $reason = $pause->medical ? $t('pause_medical') : $pause->reason_code?->label();
            $ends = $right->endsOn();
            $rows[] = [
                'id' => $right->public_id,
                'name' => $card->name,
                'initials' => Initials::of($card->name),
                'photo' => $card->photoUrl,
                'client' => route('clients.show', $card->publicId),
                'started' => $started,
                'back' => $started
                    ? $t('pause_back', ['date' => self::day($pause->ends_on->addDay(), $locale)])
                    : $t('pause_from', ['from' => self::day($pause->starts_on, $locale), 'to' => self::day($pause->ends_on, $locale)]),
                'meta' => implode(' · ', array_filter([
                    $reason === null ? null : $reason.', '.trans_choice('entitlements::entitlements.renewals.pause_days', $pause->days(), ['count' => $pause->days()]),
                    $ends === null ? $right->offer_name : $t('pause_offer', ['offer' => $right->offer_name, 'date' => self::day($ends, $locale, 'D MMM YYYY')]),
                ])),
                'auto' => $this->autoLine($sent->get($right->id), $today, $locale),
            ];
        }

        return $rows;
    }

    /**
     * @param  Collection<int, RenewalResponse>  $answered
     * @return list<array<string, mixed>>
     */
    private function answeredRows(Collection $answered, FollowUps $followUps, Clients $clients, StaffDirectory $staff, CarbonImmutable $today, string $locale): array
    {
        if ($answered->isEmpty()) {
            return [];
        }
        $cards = $clients->findMany(array_values(array_unique(array_map(intval(...), $answered->pluck('person_id')->all()))));
        $renewed = $followUps->renewed($answered->map(fn (RenewalResponse $r): Entitlement => $r->entitlement)->unique('id')->values(), $today);
        $names = $staff->names(array_values(array_filter(array_unique(array_map(fn (RenewalResponse $r): ?int => $r->created_by, $answered->all())))));
        $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.renewals.'.$key, $replace);

        $rows = [];
        foreach ($answered as $response) {
            $card = $cards[$response->person_id] ?? null;
            if ($card === null) {
                continue;
            }
            $when = $response->created_at->settings(['locale' => $locale])->diffForHumans();
            $by = $response->created_by === null ? null : ($names[$response->created_by] ?? null);
            $isRenewed = $renewed[$response->entitlement_id] ?? false;
            $rows[] = [
                'id' => $response->entitlement->public_id,
                'name' => $card->name,
                'code' => $card->code,
                'initials' => Initials::of($card->name),
                'photo' => $card->photoUrl,
                'client' => route('clients.show', $card->publicId),
                'offer' => $response->entitlement->offer_name,
                'summary' => $response->summary($locale),
                'tone' => match ($response->answer) {
                    RenewalAnswer::WillRenew => 'success',
                    RenewalAnswer::CallBack => 'warning',
                    RenewalAnswer::NotRenewing => 'neutral',
                },
                'noted' => $by === null ? $t('noted_when', ['when' => $when]) : $t('noted_by', ['who' => $by, 'when' => $when]),
                'renewed' => $isRenewed,
                'back' => match (true) {
                    $isRenewed || $response->follow_up_on === null => null,
                    $response->follow_up_on->gt($today) => $t('comes_back', ['date' => self::day($response->follow_up_on, $locale)]),
                    default => $t('back_now'),
                },
            ];
        }

        return $rows;
    }

    /**
     * @param  array{from: CarbonImmutable, to: CarbonImmutable, due: int, renewed: int, reasons: array<string, int>}  $month
     * @return array<string, mixed>
     */
    private function month(array $month, string $branch, string $locale): array
    {
        $max = max([1, ...array_values($month['reasons'])]);
        $name = $month['from']->settings(['locale' => $locale])->isoFormat('MMMM');

        return [
            'title' => Translate::text('entitlements::entitlements.renewals.month_title', ['month' => mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1), 'branch' => $branch]),
            'period' => Translate::text('entitlements::entitlements.renewals.month_period', ['from' => self::day($month['from'], $locale, 'D MMM'), 'to' => self::day($month['to'], $locale, 'D MMM')]),
            'due' => $month['due'],
            'renewed' => $month['renewed'],
            'rate' => $month['due'] === 0 ? 0 : (int) round($month['renewed'] / $month['due'] * 100),
            'reasons' => array_map(fn (string $detail, int $count): array => [
                'label' => RenewalAnswer::NotRenewing->detailLabel($detail),
                'count' => $count,
                'width' => (int) round($count / $max * 100),
            ], array_keys($month['reasons']), array_values($month['reasons'])),
        ];
    }

    /**
     * Les jours proposés pour rappeler : demain, puis le prochain vendredi et le prochain lundi.
     *
     * @return list<array{value: string, label: string}>
     */
    private static function callDays(CarbonImmutable $today, string $locale): array
    {
        $tomorrow = $today->addDay();
        $days = [$tomorrow, $tomorrow->next(CarbonInterface::FRIDAY), $tomorrow->next(CarbonInterface::MONDAY)];
        usort($days, fn (CarbonImmutable $a, CarbonImmutable $b): int => $a->getTimestamp() <=> $b->getTimestamp());

        $options = [];
        foreach ($days as $day) {
            $label = $day->equalTo($tomorrow)
                ? Translate::text('entitlements::entitlements.renewals.tomorrow')
                : $day->settings(['locale' => $locale])->isoFormat('dddd D');
            $options[] = ['value' => $day->toDateString(), 'label' => mb_strtoupper(mb_substr($label, 0, 1)).mb_substr($label, 1)];
        }

        return $options;
    }

    /** Une date courte, insécable (« jeu. 17 déc. »). */
    private static function day(CarbonImmutable $day, string $locale, string $format = 'ddd D MMM'): string
    {
        return str_replace(' ', "\u{00A0}", $day->settings(['locale' => $locale])->isoFormat($format));
    }

    private function right(string $id): Entitlement
    {
        return Entitlement::query()->with('pauses')->where('public_id', $id)->firstOrFail();
    }

    private function firstName(?ClientCard $card): string
    {
        if ($card === null) {
            return '';
        }

        return $card->firstName !== '' ? $card->firstName : explode(' ', $card->name)[0];
    }

    private function actorId(): ?int
    {
        $id = auth()->id();

        return is_int($id) ? $id : null;
    }
}
