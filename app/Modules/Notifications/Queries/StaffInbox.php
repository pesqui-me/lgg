<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Queries;

use App\Modules\Identity\Contracts\StaffDirectory;
use App\Modules\Notifications\Data\InboxItem;
use App\Modules\Notifications\Models\StaffNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Lecture des notifications visibles dans l'application pour une personne.
 */
final readonly class StaffInbox
{
    public function __construct(
        private MessageRenderer $renderer,
        private StaffDirectory $staff,
    ) {}

    public function unreadCount(int $staffId): int
    {
        return $this->query($staffId)->whereNull('read_at')->count();
    }

    /**
     * @return list<InboxItem>
     */
    public function latest(int $staffId, int $limit = 6): array
    {
        $notifications = $this->query($staffId)->latest('id')->limit($limit)->get();

        return $this->present($staffId, $notifications);
    }

    /**
     * @return LengthAwarePaginator<int, InboxItem>
     */
    public function page(int $staffId, bool $openActionsOnly, int $perPage = 20): LengthAwarePaginator
    {
        $paginator = $this->query($staffId)
            ->when($openActionsOnly, fn (Builder $q) => $q->whereNotNull('action_key')->whereNull('resolved_at'))
            ->latest('id')
            ->paginate($perPage);

        return new LengthAwarePaginator(
            $this->present($staffId, $paginator->getCollection()),
            $paginator->total(),
            $paginator->perPage(),
            $paginator->currentPage(),
            ['path' => $paginator->path(), 'pageName' => $paginator->getPageName()],
        );
    }

    public function openActionsCount(int $staffId): int
    {
        return $this->query($staffId)->whereNotNull('action_key')->whereNull('resolved_at')->count();
    }

    /**
     * @return Builder<StaffNotification>
     */
    private function query(int $staffId): Builder
    {
        return StaffNotification::query()->where('staff_id', $staffId)->where('is_in_app', true);
    }

    /**
     * @param  iterable<StaffNotification>  $notifications
     * @return list<InboxItem>
     */
    private function present(int $staffId, iterable $notifications): array
    {
        $contact = $this->staff->contact($staffId);
        $locale = $contact?->locale;
        $name = $contact->name ?? '';

        $items = [];
        foreach ($notifications as $n) {
            $message = $this->renderer->render($n, $locale, $name);
            $items[] = new InboxItem(
                $n->public_id,
                $message->title,
                $message->body,
                $n->importance,
                $n->read_at !== null,
                $n->action_key !== null && $n->resolved_at === null,
                $n->created_at,
                self::link($n->data['link'] ?? null),
            );
        }

        return $items;
    }

    /** Seulement un chemin de l'application : jamais une adresse extérieure. */
    private static function link(mixed $link): ?string
    {
        return is_string($link) && preg_match('#^/(?![/\\\\])\S*$#', $link) === 1 ? $link : null;
    }
}
