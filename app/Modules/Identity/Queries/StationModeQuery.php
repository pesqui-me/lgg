<?php

declare(strict_types=1);

namespace App\Modules\Identity\Queries;

use App\Modules\Identity\Contracts\StationMode;
use App\Modules\Identity\Data\StationView;
use App\Modules\Identity\Http\StationSession;
use App\Modules\Identity\Models\Station;
use App\Modules\Organization\Contracts\Settings;

final readonly class StationModeQuery implements StationMode
{
    public function __construct(private Settings $settings) {}

    public function current(): ?StationView
    {
        $id = StationSession::id();
        $station = $id === null ? null : Station::query()->withoutGlobalScope('branch')->find($id);
        if ($station === null) {
            return null;
        }

        return new StationView($station->id, $station->name, $this->lockSeconds($station->branch_id));
    }

    public function lockSeconds(int $branchId): int
    {
        return max(1, (int) $this->settings->get('identity.station_lock_minutes', $branchId)) * 60;
    }
}
