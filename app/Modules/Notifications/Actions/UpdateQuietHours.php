<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Actions;

use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Support\Facades\DB;

/**
 * Heures calmes d'une personne : pendant ce créneau, seules les notifications urgentes partent ;
 * les autres attendent la fin du créneau.
 */
final readonly class UpdateQuietHours
{
    public function __construct(private UpdateSetting $settings) {}

    public function handle(int $staffId, bool $enabled, string $start, string $end): void
    {
        DB::transaction(function () use ($staffId, $enabled, $start, $end): void {
            $this->settings->handle('notifications.quiet_enabled', $enabled, SettingScope::Person, $staffId, $staffId);
            $this->settings->handle('notifications.quiet_start', $start, SettingScope::Person, $staffId, $staffId);
            $this->settings->handle('notifications.quiet_end', $end, SettingScope::Person, $staffId, $staffId);
        });
    }
}
