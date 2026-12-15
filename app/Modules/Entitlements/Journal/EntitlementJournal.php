<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Journal;

use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Support\Clients\JournalEntry;
use App\Support\Clients\JournalSource;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * La vie de l'abonnement dans le journal de la fiche : accordé, mis en pause (ou pause demandée
 * depuis le téléphone, refusée, retirée), repris, annulé.
 */
final readonly class EntitlementJournal implements JournalSource
{
    public function entries(int $personId, int $limit): array
    {
        $locale = app()->getLocale();
        $day = fn (mixed $date): string => is_string($date) ? CarbonImmutable::parse($date)->settings(['locale' => $locale])->isoFormat('D MMM') : '';

        return array_values(EntitlementEvent::query()
            ->join('entitlements', 'entitlements.id', '=', 'entitlement_events.entitlement_id')
            ->where('entitlements.person_id', $personId)
            ->whereIn('entitlement_events.type', ['granted', 'paused', 'resumed', 'cancelled', 'shifted', 'started_early', 'pause_requested', 'pause_refused', 'pause_withdrawn'])
            ->orderByDesc('entitlement_events.created_at')
            ->orderByDesc('entitlement_events.id')
            ->limit($limit)
            ->get(['entitlement_events.*', 'entitlements.offer_name'])
            ->map(function (EntitlementEvent $event) use ($day): JournalEntry {
                $data = $event->data ?? [];
                $offer = (string) $event->getAttribute('offer_name');
                $t = fn (string $key, array $replace = []): string => Translate::text('entitlements::entitlements.journal.'.$key, $replace + ['offer' => $offer]);
                [$icon, $text] = match ($event->type) {
                    'granted' => ['calendar-clock', $t('granted', ['date' => $day($data['starts_on'] ?? null)])],
                    'paused' => ['pause', trans_choice('entitlements::entitlements.journal.paused', (int) ($data['days'] ?? 0), ['count' => (int) ($data['days'] ?? 0), 'from' => $day($data['from'] ?? null), 'to' => $day($data['to'] ?? null), 'offer' => $offer])],
                    'resumed' => ['refresh-cw', $t('resumed')],
                    // Décalé par la pause ou la reprise de l'abonnement qu'il suit.
                    'shifted' => ['calendar-clock', $t('shifted', ['date' => $day($data['to'] ?? null), 'after' => is_string($data['after'] ?? null) ? $data['after'] : ''])],
                    'started_early' => ['play', $t('started_early', ['date' => $day($data['from'] ?? null)])],
                    // Demandes de pause envoyées par le client depuis son téléphone.
                    'pause_requested', 'pause_refused', 'pause_withdrawn' => [$event->type === 'pause_requested' ? 'smartphone' : 'circle-x', $t($event->type, ['from' => $day($data['from'] ?? null), 'to' => $day($data['to'] ?? null)])],
                    default => ['circle-x', $t('cancelled')],
                };
                $reason = $event->type === 'cancelled' && is_string($data['reason'] ?? null) ? $data['reason'] : null;

                return new JournalEntry($event->created_at, 'rights', $icon, $text, $event->created_by, detail: $reason);
            })
            ->all());
    }
}
