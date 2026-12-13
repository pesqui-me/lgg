<?php

declare(strict_types=1);

namespace App\Modules\Identity\Actions;

use App\Modules\Identity\Models\Staff;
use Illuminate\Support\Facades\Auth;

/**
 * Ouvre la session d'un membre du personnel dont l'identité est vérifiée.
 */
final readonly class CompleteLogin
{
    public function handle(Staff $staff, bool $remember): void
    {
        Auth::guard('web')->login($staff, $remember);
    }
}
