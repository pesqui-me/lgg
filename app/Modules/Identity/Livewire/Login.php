<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\AttemptLogin;
use App\Modules\Identity\Actions\CompleteLogin;
use App\Modules\Identity\Actions\SendLoginCode;
use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Http\PendingLogin;
use App\Modules\Identity\Queries\LoginPolicy;
use App\Modules\Identity\Queries\TrustedDevices;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('layouts::auth')]
final class Login extends Component
{
    #[Validate('required|email|max:190')]
    public string $email = '';

    #[Validate('required|string|max:255')]
    public string $password = '';

    public bool $remember = true;

    public function login(AttemptLogin $attempt, LoginPolicy $policy, TrustedDevices $devices, SendLoginCode $send, CompleteLogin $complete): void
    {
        $this->validate();

        try {
            $staff = $attempt->handle($this->email, $this->password, (string) request()->ip());
        } catch (LoginRefused $e) {
            $this->reset('password');
            $this->addError('email', $e->getMessage());

            return;
        }

        if ($policy->needsCode($staff) && ! $devices->trusts($staff->id, request()->cookie(TrustedDevices::COOKIE))) {
            try {
                $send->handle($staff);
            } catch (LoginRefused) {
                // Un code est parti il y a moins d'une minute : on le garde.
            }
            PendingLogin::start($staff, $this->remember);
            $this->redirectRoute('login.code', navigate: false);

            return;
        }

        $complete->handle($staff, $this->remember);
        session()->regenerate();
        $this->redirectIntended(route('admin.home'), navigate: false);
    }

    public function render(Branches $branches, Settings $settings): View
    {
        $ids = $branches->activeIds();
        $names = $branches->names();
        $timezone = ($ids === [] ? null : $branches->timezone($ids[0])) ?? (string) config('app.timezone');
        $hour = CarbonImmutable::now($timezone)->hour;

        return view('identity::livewire.login', [
            'greeting' => Translate::text($hour >= 5 && $hour < 18 ? 'identity::auth.login.greeting_day' : 'identity::auth.login.greeting_evening'),
            // Une seule succursale : on la nomme, comme sur un panneau à l'entrée.
            'place' => count($names) === 1 ? (string) reset($names) : null,
            'codeNote' => $settings->get('identity.login_code') === true,
            'days' => TrustedDevices::DAYS,
        ])->title(Translate::text('identity::auth.login.title'));
    }
}
