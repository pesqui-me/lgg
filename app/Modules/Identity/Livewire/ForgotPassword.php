<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\RequestPasswordReset;
use App\Modules\Identity\Exceptions\LoginRefused;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Validate;
use Livewire\Component;

#[Layout('layouts::guest')]
final class ForgotPassword extends Component
{
    #[Validate('required|email|max:190')]
    public string $email = '';

    public bool $sent = false;

    public function send(RequestPasswordReset $request): void
    {
        $this->validate();

        try {
            $request->handle($this->email, (string) request()->ip());
        } catch (LoginRefused $e) {
            $this->addError('email', $e->getMessage());

            return;
        }

        $this->sent = true;
    }

    public function render(): View
    {
        return view('identity::livewire.forgot-password')->title(Translate::text('identity::auth.forgot.title'));
    }
}
