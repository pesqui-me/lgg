<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Livewire;

use App\Modules\Notifications\Queries\StaffInbox;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Accueils du gérant et des admins : « À décider », les notifications qui attendent une action.
 */
final class HomeDecide extends Component
{
    private const int SHOWN = 4;

    public function render(StaffInbox $inbox): View
    {
        $staffId = auth()->id();
        $items = [];
        $total = 0;

        if (is_int($staffId)) {
            $page = $inbox->page($staffId, true, self::SHOWN);
            $items = $page->items();
            $total = $page->total();
        }

        return view('notifications::livewire.home-decide', [
            'items' => $items,
            'total' => $total,
            'locale' => app()->getLocale(),
        ]);
    }
}
