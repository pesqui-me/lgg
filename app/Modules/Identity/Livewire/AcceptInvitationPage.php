<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\AcceptInvitation;
use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Models\Staff;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts::guest')]
final class AcceptInvitationPage extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    public string $name = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
        $this->name = (string) Staff::query()->where('email', mb_strtolower($this->email))->value('name');
    }

    public function accept(AcceptInvitation $accept): void
    {
        $this->validate([
            'password' => ['required', 'string', 'min:10', 'max:255', 'confirmed'],
        ]);

        try {
            $staff = $accept->handle($this->email, $this->token, $this->password);
        } catch (LoginRefused $e) {
            $this->addError('password', $e->getMessage());

            return;
        }

        Auth::login($staff);
        session()->regenerate();
        $this->redirect(route('admin.home'));
    }

    public function render(): View
    {
        return view('identity::livewire.accept-invitation')->title(Translate::text('identity::auth.invitation.title'));
    }
}
