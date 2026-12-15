<?php

declare(strict_types=1);

namespace App\Modules\Entitlements\Events;

use App\Support\Notifications\NotifiableEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Le point du lundi d'une succursale est prêt : le gérant et la direction (par défaut) reçoivent
 * le résumé de la semaine et le lien vers la page du point.
 */
final readonly class WeeklyReportReady implements NotifiableEvent, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const string KEY = 'entitlements.weekly_report';

    public function __construct(
        public int $branchId,
        public string $branch,
        /** « du 7 au 13 déc. » */
        public string $week,
        /** « 18 renouvelés sur 25 (72 %), 7 pas renouvelés… » */
        public string $summary,
        public int $due,
        public int $lost,
        public string $link,
    ) {}

    public function notificationKey(): string
    {
        return self::KEY;
    }

    public function notificationBranchId(): int
    {
        return $this->branchId;
    }

    public function notificationSubjectStaffId(): ?int
    {
        return null;
    }

    public function notificationData(): array
    {
        return ['branch' => $this->branch, 'week' => $this->week, 'summary' => $this->summary, 'due' => $this->due, 'lost' => $this->lost, 'link' => $this->link];
    }

    public function notificationActionKey(): ?string
    {
        return null;
    }
}
