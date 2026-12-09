<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire;

use App\Modules\Notifications\Actions\MarkAsRead;
use App\Modules\Notifications\Queries\StaffInbox;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Page des notifications : tout, ou seulement ce qui reste à traiter.
 */
#[Layout('layouts::admin')]
final class Inbox extends Component
{
    use WithPagination;

    #[Url(as: 'vue')]
    public string $tab = 'all';

    public function updatedTab(): void
    {
        $this->tab = $this->tab === 'todo' ? 'todo' : 'all';
        $this->resetPage();
    }

    public function markAllRead(MarkAsRead $mark): void
    {
        $mark->handle($this->staffId());
        $this->dispatch('notifications-read');
    }

    public function markRead(string $id, MarkAsRead $mark): void
    {
        $mark->handle($this->staffId(), [$id]);
        $this->dispatch('notifications-read');
    }

    #[On('notifications-read')]
    public function refresh(): void {}

    public function render(StaffInbox $inbox): View
    {
        $staffId = $this->staffId();

        return view('notifications::livewire.inbox', [
            'items' => $inbox->page($staffId, $this->tab === 'todo'),
            'unread' => $inbox->unreadCount($staffId),
            'todo' => $inbox->openActionsCount($staffId),
        ])->title(Translate::text('notifications::notifications.inbox.title'));
    }

    private function staffId(): int
    {
        $id = auth()->id();

        return is_int($id) ? $id : 0;
    }
}
