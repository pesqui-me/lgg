<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\AcceptInvitation;
use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Queries\StaffAccess;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

#[Layout('layouts::auth')]
final class AcceptInvitationPage extends Component
{
    #[Locked]
    public string $token = '';

    #[Locked]
    public string $email = '';

    public string $name = '';

    #[Locked]
    public bool $reset = false;

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->email = (string) request()->query('email', '');
        $this->reset = request()->query('oubli') !== null;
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
        // Premier jour : l'équipe d'une succursale choisit tout de suite son code de poste.
        $this->redirect(app(StaffAccess::class)->branchIds($staff) === null
            ? route('admin.home')
            : route('account.show', ['bienvenue' => 1]));
    }

    public function render(): View
    {
        return view('identity::livewire.accept-invitation')->title(Translate::text($this->reset ? 'identity::auth.reset.title' : 'identity::auth.invitation.title'));
    }
}
