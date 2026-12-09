<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\AttemptLogin;
use App\Modules\Identity\Exceptions\LoginRefused;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('layouts::guest')]
final class Login extends Component
{
    #[Validate('required|email|max:190')]
    public string $email = '';

    #[Validate('required|string|max:255')]
    public string $password = '';

    public bool $remember = false;

    public function login(AttemptLogin $attempt): void
    {
        $this->validate();

        try {
            $attempt->handle($this->email, $this->password, $this->remember, (string) request()->ip());
        } catch (LoginRefused $e) {
            $this->reset('password');
            $this->addError('email', $e->getMessage());

            return;
        }

        session()->regenerate();
        $this->redirectIntended(route('admin.home'), navigate: false);
    }

    public function render(): View
    {
        return view('identity::livewire.login')->title(Translate::text('identity::auth.login.title'));
    }
}
