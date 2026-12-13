<?php

declare(strict_types=1);

namespace App\Modules\Shell\Http\Controllers;

use App\Modules\Shell\View\Shell;
use Illuminate\Contracts\View\View;

/**
 * Page des réglages : seulement ce que la personne a le droit de régler.
 */
final class SettingsController
{
    public function __invoke(Shell $shell): View
    {
        $entries = $shell->settings();
        abort_if($entries === [], 403);

        return view('shell::settings', ['entries' => $entries]);
    }
}
