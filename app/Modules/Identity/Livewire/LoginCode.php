<?php

declare(strict_types=1);

namespace App\Modules\Identity\Livewire;

use App\Modules\Identity\Actions\CompleteLogin;
use App\Modules\Identity\Actions\SendLoginCode;
use App\Modules\Identity\Actions\TrustDevice;
use App\Modules\Identity\Actions\VerifyLoginCode;
use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Http\PendingLogin;
use App\Modules\Identity\Queries\TrustedDevices;
use App\Support\I18n\Translate;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cookie;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Deuxième étape de la connexion : le code reçu par e-mail.
 */
#[Layout('layouts::auth')]
final class LoginCode extends Component
{
    public string $code = '';

    public bool $trust = true;

    public string $notice = '';

    public bool $noticeIsError = false;

    /** Code annulé (expiré ou trop d'erreurs) : il faut repasser par la connexion. */
    public bool $restart = false;

    public function mount(): void
    {
        if (PendingLogin::staff() === null) {
            $this->redirectRoute('login', navigate: false);
        }
    }

    public function verify(VerifyLoginCode $verify, CompleteLogin $complete, TrustDevice $trustDevice): void
    {
        $staff = PendingLogin::staff();
        if ($staff === null) {
            $this->redirectRoute('login', navigate: false);

            return;
        }

        $this->notice = '';
        $this->noticeIsError = false;
        $this->code = (string) preg_replace('/\D/', '', $this->code);
        if (strlen($this->code) !== 6) {
            $this->addError('code', Translate::text('identity::auth.code.hint'));

            return;
        }

        try {
            $verify->handle($staff, $this->code);
        } catch (LoginRefused $e) {
            $this->reset('code');
            $this->addError('code', $e->getMessage());
            // Plus aucun code valable : la prochaine étape est de se reconnecter.
            $this->restart = ! $this->stillValid($staff->id);

            return;
        }

        $complete->handle($staff, PendingLogin::remember());
        if ($this->trust) {
            $token = $trustDevice->handle($staff, request()->userAgent());
            Cookie::queue(Cookie::make(TrustedDevices::COOKIE, $token, TrustedDevices::DAYS * 24 * 60, httpOnly: true));
        }

        PendingLogin::forget();
        session()->regenerate();
        $this->redirectIntended(route('admin.home'), navigate: false);
    }

    public function resend(SendLoginCode $send): void
    {
        $staff = PendingLogin::staff();
        if ($staff === null) {
            $this->redirectRoute('login', navigate: false);

            return;
        }

        $this->resetErrorBag();
        try {
            $send->handle($staff);
            $this->restart = false;
            $this->noticeIsError = false;
            $this->notice = Translate::text('identity::auth.code.resent');
        } catch (LoginRefused $e) {
            $this->noticeIsError = true;
            $this->notice = $e->getMessage();
        }
    }

    public function render(): View
    {
        $staff = PendingLogin::staff();

        return view('identity::livewire.login-code', [
            'email' => $staff === null ? '' : self::mask($staff->email),
            'minutes' => SendLoginCode::VALID_MINUTES,
            'days' => TrustedDevices::DAYS,
        ])->title(Translate::text('identity::auth.code.title'));
    }

    /** « rachid@votreclub.com » devient « r•••••@votreclub.com ». */
    public static function mask(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).str_repeat('•', max(1, min(5, mb_strlen($local) - 1))).'@'.$domain;
    }

    private function stillValid(int $staffId): bool
    {
        return cache()->has(SendLoginCode::codeKey($staffId));
    }
}
