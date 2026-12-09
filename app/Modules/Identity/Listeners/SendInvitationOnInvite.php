<?php

declare(strict_types=1);

namespace App\Modules\Identity\Listeners;

use App\Modules\Identity\Actions\SendInvitation;
use App\Modules\Identity\Events\StaffInvited;
use App\Modules\Identity\Models\Staff;

final readonly class SendInvitationOnInvite
{
    public function __construct(private SendInvitation $send) {}

    public function handle(StaffInvited $event): void
    {
        $staff = Staff::query()->find($event->staffId);
        if ($staff !== null) {
            $this->send->handle($staff);
        }
    }
}
