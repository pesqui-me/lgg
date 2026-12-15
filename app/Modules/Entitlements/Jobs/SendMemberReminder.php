<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Jobs;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Entitlements\Enums\ReminderStatus;
use App\Modules\Entitlements\Mail\MemberReminderMail;
use App\Modules\Entitlements\Models\EntitlementReminder;
use App\Modules\Entitlements\Queries\ReminderMessage;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Envoie un rappel automatique par e-mail, dans la langue de la salle. */
final class SendMemberReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly int $reminderId) {}

    public function handle(Clients $clients, ReminderMessage $message, Settings $settings): void
    {
        $reminder = EntitlementReminder::query()->withoutGlobalScope('branch')->with('entitlement.pauses')->find($this->reminderId);
        if ($reminder === null || $reminder->status !== ReminderStatus::Queued) {
            return;
        }
        $right = $reminder->entitlement;
        if ($right->cancelled_at !== null) {
            $reminder->update(['status' => ReminderStatus::Off, 'error' => 'cancelled']);

            return;
        }
        $card = $clients->findById($reminder->person_id);
        if ($card === null || ! self::reachable($card->email)) {
            $reminder->update(['status' => ReminderStatus::NoEmail]);

            return;
        }

        $locale = (string) $settings->get('organization.locale', $reminder->branch_id);
        Mail::to((string) $card->email, $card->name)->locale($locale)
            ->send(new MemberReminderMail($message->for($reminder->kind, $right, $card, $reminder->due_on, $locale)));

        $reminder->update(['status' => ReminderStatus::Sent, 'sent_at' => CarbonImmutable::now(), 'error' => null]);
    }

    /** Une adresse e-mail utilisable. */
    public static function reachable(?string $email): bool
    {
        return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public function failed(?Throwable $exception): void
    {
        // Le message d'erreur du serveur d'e-mail peut citer l'adresse : on ne garde que son type.
        EntitlementReminder::query()->withoutGlobalScope('branch')->whereKey($this->reminderId)->update([
            'status' => ReminderStatus::Failed->value,
            'error' => $exception === null ? 'unknown' : mb_substr(class_basename($exception), 0, 255),
        ]);
    }
}
