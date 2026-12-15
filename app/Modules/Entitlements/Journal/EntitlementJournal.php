<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Journal;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Actions\CloseBranch;
use App\Modules\Entitlements\Enums\ClosureReason;
use App\Modules\Entitlements\Enums\ReminderStatus;
use App\Modules\Entitlements\Models\AccessBlock;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementGift;
use App\Modules\Entitlements\Models\EntitlementReminder;
use App\Modules\Entitlements\Models\EntitlementTransfer;
use App\Modules\Entitlements\Models\RenewalResponse;
use App\Modules\Organization\Contracts\Branches;
use App\Support\Clients\JournalEntry;
use App\Support\Clients\JournalSource;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * La vie de l'abonnement dans le journal de la fiche : accordé, mis en pause (ou pause demandée
 * depuis le téléphone, refusée, retirée), repris, jours offerts (ou demandés à la direction),
 * annulé, transféré (à qui, de qui, ou dans quelle salle), et les réponses du client aux relances.
 */
final readonly class EntitlementJournal implements JournalSource
{
    public function __construct(private Clients $clients, private Branches $branches) {}

    public function entries(int $personId, int $limit): array
    {
        $locale = app()->getLocale();
        $day = fn (mixed $date): string => is_string($date) ? CarbonImmutable::parse($date)->settings(['locale' => $locale])->isoFormat('D MMM') : '';

        $events = array_values(EntitlementEvent::query()
            ->join('entitlements', 'entitlements.id', '=', 'entitlement_events.entitlement_id')
            ->where('entitlements.person_id', $personId)
            ->whereIn('entitlement_events.type', ['granted', 'paused', 'resumed', 'cancelled', 'shifted', 'started_early', 'pause_requested', 'pause_refused', 'pause_withdrawn', 'closure', 'closure_cancelled', 'plan_changed', 'plan_change_undone'])
            ->orderByDesc('entitlement_events.created_at')
            ->orderByDesc('entitlement_events.id')
            ->limit($limit)
            ->get(['entitlement_events.*', 'entitlements.offer_name'])
            ->map(function (EntitlementEvent $event) use ($day): JournalEntry {
                $data = $event->data ?? [];
                $offer = (string) $event->getAttribute('offer_name');
                $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.journal.'.$key, $replace + ['offer' => $offer]);
                [$icon, $text] = match ($event->type) {
                    // Repris de l'ancien logiciel (fichier importé par la direction) : dit tel quel.
                    'granted' => ['calendar-clock', $t(($data['source'] ?? null) === 'import' ? 'imported' : 'granted', ['date' => $day($data['starts_on'] ?? null)])],
                    'paused' => ['pause', trans_choice('entitlements::entitlements.journal.paused', (int) ($data['days'] ?? 0), ['count' => (int) ($data['days'] ?? 0), 'from' => $day($data['from'] ?? null), 'to' => $day($data['to'] ?? null), 'offer' => $offer])],
                    'resumed' => ['refresh-cw', $t('resumed')],
                    // Décalé par la pause ou la reprise de l'abonnement qu'il suit.
                    'shifted' => ['calendar-clock', $t('shifted', ['date' => $day($data['to'] ?? null), 'after' => is_string($data['after'] ?? null) ? $data['after'] : ''])],
                    'started_early' => ['play', $t('started_early', ['date' => $day($data['from'] ?? null)])],
                    // Demandes de pause envoyées par le client depuis son téléphone.
                    'pause_requested', 'pause_refused', 'pause_withdrawn' => [$event->type === 'pause_requested' ? 'smartphone' : 'circle-x', $t($event->type, ['from' => $day($data['from'] ?? null), 'to' => $day($data['to'] ?? null)])],
                    // Fermeture exceptionnelle de la salle : les jours rendus, ou repris si elle est annulée.
                    'closure', 'closure_cancelled' => [$event->type === 'closure' ? 'calendar-x' : 'undo-2', trans_choice('entitlements::entitlements.journal.'.$event->type, abs((int) ($data['days'] ?? 0)), [
                        'count' => abs((int) ($data['days'] ?? 0)),
                        'offer' => $offer,
                        'dates' => self::closureDates($data['first'] ?? null, $data['last'] ?? null),
                        'reason' => ClosureReason::tryFrom(is_string($data['reason'] ?? null) ? $data['reason'] : '')?->label() ?? '',
                    ])],
                    // Changement de formule : l'abonnement s'arrête la veille, ses jours payés restants vont en avoir.
                    'plan_changed' => ['repeat', trans_choice('entitlements::entitlements.journal.plan_changed', (int) ($data['credit_days'] ?? 0), [
                        'count' => (int) ($data['credit_days'] ?? 0),
                        'offer' => $offer,
                        'date' => $day($data['to'] ?? null),
                    ])],
                    'plan_change_undone' => ['undo-2', $t('plan_change_undone', ['date' => $day($data['to'] ?? null)])],
                    default => ['circle-x', $t('cancelled')],
                };
                $reason = $event->type === 'cancelled' && is_string($data['reason'] ?? null) ? $data['reason'] : null;

                return new JournalEntry($event->created_at, 'rights', $icon, $text, $event->created_by, detail: $reason);
            })
            ->all());

        // Les réponses aux relances ; une réponse corrigée dans le quart d'heure était une erreur.
        $answers = RenewalResponse::query()->withoutGlobalScope('branch')
            ->with('entitlement')
            ->where('person_id', $personId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->reject(fn (RenewalResponse $r): bool => $r->cleared_at !== null && $r->cleared_at->lt($r->created_at->addMinutes(15)))
            ->map(fn (RenewalResponse $r): JournalEntry => new JournalEntry(
                $r->created_at,
                'rights',
                'message-circle',
                Translate::text('entitlements::entitlements.journal.answer', ['offer' => $r->entitlement->offer_name, 'answer' => $r->summary($locale)]),
                $r->created_by,
            ))
            ->all();

        // Les rappels automatiques : partis, ou pas d'e-mail pour les recevoir.
        $reminders = EntitlementReminder::query()->withoutGlobalScope('branch')
            ->with('entitlement')
            ->where('person_id', $personId)
            ->whereIn('status', [ReminderStatus::Sent->value, ReminderStatus::NoEmail->value])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (EntitlementReminder $r): JournalEntry => new JournalEntry(
                $r->sent_at ?? $r->created_at,
                'rights',
                'mail',
                Translate::text('entitlements::entitlements.journal.'.($r->status === ReminderStatus::Sent ? 'reminder_sent' : 'reminder_no_email'), [
                    'offer' => $r->entitlement->offer_name,
                    'moment' => Translate::text('entitlements::entitlements.reminders.moments.'.$r->kind->value),
                ]),
                null,
            ))
            ->all();

        $all = [...$events, ...array_values($answers), ...array_values($reminders), ...$this->gifts($personId, $limit), ...$this->blocks($personId, $limit), ...$this->transfers($personId, $limit)];
        usort($all, fn (JournalEntry $a, JournalEntry $b): int => $b->at <=> $a->at);

        return array_slice($all, 0, $limit);
    }

    /** « le ven. 25 déc. » ou « du 4 au 6 janv. ». */
    private static function closureDates(mixed $first, mixed $last): string
    {
        return is_string($first) && is_string($last) ? CloseBranch::between(CarbonImmutable::parse($first), CarbonImmutable::parse($last)) : '';
    }

    /**
     * Les jours offerts, avec leur motif et leur précision : accordés, demandés à la direction,
     * refusés (avec son mot) ou retirés.
     *
     * @return list<JournalEntry>
     */
    private function gifts(int $personId, int $limit): array
    {
        $lines = [];
        $gifts = EntitlementGift::query()->withoutGlobalScope('branch')
            ->with('entitlement')
            ->where('person_id', $personId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        foreach ($gifts as $gift) {
            $replace = ['count' => $gift->days, 'offer' => $gift->entitlement->offer_name, 'reason' => $gift->reason->label()];
            $say = fn (string $key): string => trans_choice('entitlements::entitlements.journal.'.$key, $gift->days, $replace);
            if ($gift->requested_by !== null) {
                $lines[] = new JournalEntry($gift->created_at, 'rights', 'send', $say('gift_requested'), $gift->requested_by, detail: $gift->detail);
            }
            if ($gift->granted_on !== null) {
                $lines[] = new JournalEntry($gift->decided_at ?? $gift->created_at, 'rights', 'gift', $say('gifted'), $gift->decided_by, detail: $gift->requested_by === null ? $gift->detail : null);
            } elseif ($gift->withdrawn_at !== null) {
                $lines[] = new JournalEntry($gift->withdrawn_at, 'rights', 'undo-2', $say('gift_withdrawn'), null);
            } elseif ($gift->decided_at !== null) {
                $lines[] = new JournalEntry($gift->decided_at, 'rights', 'circle-x', $say('gift_refused'), $gift->decided_by, detail: $gift->refusal);
            }
        }

        return $lines;
    }

    /**
     * Les transferts : donné à quelqu'un, reçu de quelqu'un, ou passé dans une autre salle ; le
     * motif en détail.
     *
     * @return list<JournalEntry>
     */
    private function transfers(int $personId, int $limit): array
    {
        $transfers = EntitlementTransfer::query()->withoutGlobalScope('branch')
            ->with(['from', 'to'])
            ->where(fn ($q) => $q->where('from_person_id', $personId)->orWhere('to_person_id', $personId))
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        if ($transfers->isEmpty()) {
            return [];
        }
        $people = $this->clients->findMany(array_values(array_unique($transfers->flatMap(fn (EntitlementTransfer $t): array => [$t->from_person_id, $t->to_person_id])->all())));
        $branches = $this->branches->names();
        $locale = app()->getLocale();
        $lines = [];
        foreach ($transfers as $t) {
            $way = match (true) {
                $t->from_person_id === $t->to_person_id => 'moved',
                $t->from_person_id === $personId => 'out',
                default => 'in',
            };
            $other = $way === 'out' ? $t->to_person_id : $t->from_person_id;
            $count = $t->sessions ?? $t->days ?? 0;
            $lines[] = new JournalEntry($t->created_at, 'rights', 'arrow-right-left', trans_choice('entitlements::entitlements.journal.transfer_'.$way.($t->sessions !== null ? '_sessions' : ''), $count, [
                'count' => $count,
                'offer' => $t->from->offer_name,
                'name' => $people[$other]->name ?? Translate::text('entitlements::entitlements.transfer.someone'),
                'branch' => $branches[$t->to_branch_id] ?? '',
                'from' => $branches[$t->branch_id] ?? '',
                'date' => $t->to->starts_on->settings(['locale' => $locale])->isoFormat('D MMM'),
            ]), $t->created_by, detail: $t->reasonText());
        }

        return $lines;
    }

    /**
     * Les accès bloqués (avec le motif) et débloqués.
     *
     * @return list<JournalEntry>
     */
    private function blocks(int $personId, int $limit): array
    {
        $lines = [];
        $blocks = AccessBlock::query()->withoutGlobalScope('branch')
            ->where('person_id', $personId)
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
        foreach ($blocks as $block) {
            $lines[] = new JournalEntry($block->created_at, 'rights', 'ban', Translate::text('entitlements::entitlements.journal.blocked', ['reason' => $block->reason->label()]), $block->blocked_by);
            if ($block->lifted_at !== null) {
                $lines[] = new JournalEntry($block->lifted_at, 'rights', 'play', Translate::text('entitlements::entitlements.journal.unblocked'), $block->lifted_by);
            }
        }

        return $lines;
    }
}
