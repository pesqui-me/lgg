<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Notifications\Channels\ChannelRegistry;
use App\Modules\Notifications\Enums\DeliveryStatus;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Queries\LocalClock;
use App\Modules\Notifications\Queries\MessageRenderer;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;

/**
 * Envoie le résumé du soir : pour chaque personne et chaque canal, un seul message qui
 * regroupe les notifications mises de côté dont l'heure de résumé de la succursale est passée.
 */
final readonly class SendDueDigests
{
    public function __construct(
        private ChannelRegistry $channels,
        private StaffDirectory $staff,
        private MessageRenderer $renderer,
        private Settings $settings,
        private LocalClock $clock,
    ) {}

    /**
     * @return int nombre de résumés envoyés
     */
    public function handle(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();

        $due = NotificationDelivery::query()
            ->with('notification')
            ->where('status', DeliveryStatus::Digest->value)
            ->orderBy('id')
            ->get()
            ->filter(function (NotificationDelivery $delivery) use ($now): bool {
                $branchId = $delivery->notification->branch_id;
                $time = (string) $this->settings->get('notifications.digest_at', $branchId);

                return $this->clock->nextOccurrence($time, $branchId, $delivery->created_at)->lessThanOrEqualTo($now);
            })
            ->groupBy(fn (NotificationDelivery $d): string => $d->notification->staff_id.'|'.$d->channel->value);

        $sent = 0;
        foreach ($due as $deliveries) {
            /** @var NotificationDelivery $first */
            $first = $deliveries->first();
            $contact = $this->staff->contact($first->notification->staff_id);
            $driver = $this->channels->driver($first->channel);
            $ids = $deliveries->pluck('id')->all();

            if ($contact === null || $contact->suspended || $driver === null || ! $driver->canReach($contact)) {
                NotificationDelivery::query()->whereKey($ids)->update([
                    'status' => DeliveryStatus::Skipped->value,
                    'error' => $driver === null ? 'channel_unavailable' : 'recipient_unreachable',
                ]);

                continue;
            }

            $messages = array_values($deliveries->map(
                fn (NotificationDelivery $d) => $this->renderer->render($d->notification, $contact->locale, $contact->name),
            )->all());

            if ($messages === []) {
                continue;
            }

            $driver->sendDigest($contact, $messages, $contact->locale);
            NotificationDelivery::query()->whereKey($ids)->update([
                'status' => DeliveryStatus::Sent->value,
                'sent_at' => $now,
                'attempts' => 1,
            ]);
            $sent++;
        }

        return $sent;
    }
}
