<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire;

use App\Modules\Notifications\Actions\MarkAsRead;
use App\Modules\Notifications\Queries\StaffInbox;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Cloche de l'en-tête : nombre de non lues et dernières notifications.
 */
final class Bell extends Component
{
    public function markAllRead(MarkAsRead $mark): void
    {
        $mark->handle($this->staffId());
        $this->dispatch('notifications-read');
    }

    #[On('notifications-read')]
    public function refresh(): void {}

    public function render(StaffInbox $inbox): View
    {
        $staffId = $this->staffId();

        return view('notifications::livewire.bell', [
            'unread' => $inbox->unreadCount($staffId),
            'items' => $inbox->latest($staffId),
        ]);
    }

    private function staffId(): int
    {
        $id = auth()->id();

        return is_int($id) ? $id : 0;
    }
}
