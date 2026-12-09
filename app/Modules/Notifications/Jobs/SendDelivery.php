<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Jobs;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Notifications\Channels\ChannelRegistry;
use App\Modules\Notifications\Enums\DeliveryStatus;
use App\Modules\Notifications\Models\NotificationDelivery;
use App\Modules\Notifications\Queries\MessageRenderer;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Envoie un message sur un canal et note le résultat dans le journal d'envoi.
 */
final class SendDelivery implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $deliveryId) {}

    public function handle(ChannelRegistry $channels, StaffDirectory $staff, MessageRenderer $renderer): void
    {
        $delivery = NotificationDelivery::query()->with('notification')->find($this->deliveryId);
        if ($delivery === null || $delivery->status !== DeliveryStatus::Queued) {
            return;
        }

        // Heures calmes : si la file a rendu le message trop tôt, on le remet à plus tard.
        if ($delivery->available_at !== null && $delivery->available_at->isFuture()) {
            $this->release((int) CarbonImmutable::now()->diffInSeconds($delivery->available_at, true));

            return;
        }

        $notification = $delivery->notification;
        $contact = $staff->contact($notification->staff_id);
        $driver = $channels->driver($delivery->channel);

        if ($contact === null || $driver === null || ! $driver->canReach($contact)) {
            $delivery->update([
                'status' => DeliveryStatus::Skipped,
                'error' => $driver === null ? 'channel_unavailable' : 'recipient_unreachable',
            ]);

            return;
        }

        $delivery->increment('attempts');
        $driver->send($contact, $renderer->render($notification, $contact->locale, $contact->name), $contact->locale);

        $delivery->update(['status' => DeliveryStatus::Sent, 'sent_at' => CarbonImmutable::now(), 'error' => null]);
    }

    public function failed(?Throwable $exception): void
    {
        NotificationDelivery::query()->whereKey($this->deliveryId)->update([
            'status' => DeliveryStatus::Failed->value,
            'error' => mb_substr($exception?->getMessage() ?? 'unknown', 0, 255),
        ]);
    }
}
