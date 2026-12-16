<?php

declare(strict_types=1);

namespace App\Modules\Sales\Jobs;

use App\Modules\Clients\Contracts\Clients;
use App\Modules\Sales\Mail\TabMail;
use App\Modules\Sales\Models\SaleTab;
use App\Modules\Sales\Models\SaleTabPayment;
use App\Modules\Sales\Queries\Tabs;
use App\Modules\Sales\Queries\TabStatement;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

/** Envoie au client son ardoise par e-mail, dans la langue de la salle : après un règlement, ou en rappel. */
final class SendTabMail implements ShouldQueue
{
    use Queueable;

    public const string PAID = 'paid';

    public const string REMINDER = 'reminder';

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /**
     * @param  'paid'|'reminder'  $kind
     */
    public function __construct(
        public readonly int $tabId,
        public readonly string $kind,
        public readonly ?int $tabPaymentId = null,
    ) {}

    public function handle(Clients $clients, TabStatement $statement): void
    {
        $tab = SaleTab::query()->withoutGlobalScope('branch')->with([...Tabs::WITH, 'payments'])->find($this->tabId);
        if ($tab === null) {
            return;
        }
        $card = $clients->findById($tab->person_id);
        if ($card === null || ! self::reachable($card->email)) {
            return;
        }
        // Un rappel n'a plus lieu d'être si l'ardoise a été réglée entre-temps.
        if ($this->kind === self::REMINDER && ! $tab->due()->isPositive()) {
            return;
        }
        $payment = $this->tabPaymentId !== null ? SaleTabPayment::query()->withoutGlobalScope('branch')->find($this->tabPaymentId) : null;
        $locale = $statement->clientLocale($tab);
        Mail::to((string) $card->email, $card->name)->locale($locale)->send(new TabMail(
            $statement->receipt($tab, $locale),
            $this->kind,
            $card->firstName !== '' ? $card->firstName : $card->name,
            $payment?->amount()->format($locale),
            $tab->due()->format($locale),
        ));
    }

    /** Une adresse e-mail utilisable. */
    public static function reachable(?string $email): bool
    {
        return $email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}
