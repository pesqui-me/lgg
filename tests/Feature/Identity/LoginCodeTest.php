<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\AttemptLogin;
use App\Modules\Identity\Actions\CompleteLogin;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SendLoginCode;
use App\Modules\Identity\Actions\TrustDevice;
use App\Modules\Identity\Actions\VerifyLoginCode;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Exceptions\LoginRefused;
use App\Modules\Identity\Http\Middleware\SetGuestLocale;
use App\Modules\Identity\Http\PendingLogin;
use App\Modules\Identity\Livewire\Login;
use App\Modules\Identity\Livewire\LoginCode;
use App\Modules\Identity\Mail\LoginCodeMail;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\TrustedDevice;
use App\Modules\Identity\Queries\LoginPolicy;
use App\Modules\Identity\Queries\TrustedDevices;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Site\Contracts\Showcase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->owner = teamMember('owner@example.test', Role::Owner, null);
});

function teamMember(string $email, Role $role, ?int $branchId): Staff
{
    $staff = app(InviteStaff::class)->handle(new NewStaff('Personne Démo', $email, $role, $branchId));
    $staff->forceFill(['password' => 'mot-de-passe-solide'])->save();

    return $staff;
}

/** Envoie un code et renvoie le code en clair, lu dans l'e-mail parti. */
function sendCode(Staff $staff): string
{
    app(SendLoginCode::class)->handle($staff);
    $code = '';
    Mail::assertSent(LoginCodeMail::class, function (LoginCodeMail $mail) use (&$code, $staff): bool {
        $code = $mail->code;

        return $mail->hasTo($staff->email);
    });

    return $code;
}

function refusal(Closure $call): ?string
{
    try {
        $call();
    } catch (LoginRefused $e) {
        return $e->getMessage();
    }

    return null;
}

describe('AttemptLogin et CompleteLogin', function (): void {
    it('vérifie le mot de passe sans ouvrir de session', function (): void {
        $staff = app(AttemptLogin::class)->handle('Owner@Example.test', 'mot-de-passe-solide', '10.0.0.1');

        expect($staff->id)->toBe($this->owner->id)
            ->and(auth()->check())->toBeFalse();

        app(CompleteLogin::class)->handle($staff, false);
        expect(auth()->id())->toBe($this->owner->id);
    });

    it('refuse un compte inconnu avec le même message qu\'un mauvais mot de passe', function (): void {
        $unknown = refusal(fn () => app(AttemptLogin::class)->handle('inconnu@example.test', 'x', '10.0.0.1'));
        $wrong = refusal(fn () => app(AttemptLogin::class)->handle('owner@example.test', 'x', '10.0.0.1'));

        expect($unknown)->toBe(__('identity::auth.login.failed'))->and($wrong)->toBe($unknown);
    });
});

describe('SendLoginCode', function (): void {
    it('envoie un code à 6 chiffres et ne garde que son empreinte', function (): void {
        $code = sendCode($this->owner);

        expect($code)->toMatch('/^\d{6}$/');
        $entry = Cache::get(SendLoginCode::codeKey($this->owner->id));
        expect($entry['hash'])->toBe(SendLoginCode::fingerprint($code))
            ->and(json_encode($entry))->not->toContain($code)
            ->and($entry['attempts'])->toBe(0);
    });

    it('attend une minute avant un nouvel envoi', function (): void {
        sendCode($this->owner);

        expect(refusal(fn () => app(SendLoginCode::class)->handle($this->owner)))->toContain('60');

        $this->travel(61)->seconds();
        expect(refusal(fn () => app(SendLoginCode::class)->handle($this->owner)))->toBeNull();
        Mail::assertSent(LoginCodeMail::class, 2);
    });
});

describe('VerifyLoginCode', function (): void {
    it('accepte le bon code une seule fois', function (): void {
        $code = sendCode($this->owner);

        expect(refusal(fn () => app(VerifyLoginCode::class)->handle($this->owner, $code)))->toBeNull()
            ->and(refusal(fn () => app(VerifyLoginCode::class)->handle($this->owner, $code)))->toBe(__('identity::auth.code.expired'));
    });

    it('compte les essais puis annule le code au 3e faux', function (): void {
        $code = sendCode($this->owner);
        $wrong = $code === '000000' ? '111111' : '000000';
        $verify = fn () => app(VerifyLoginCode::class)->handle($this->owner, $wrong);

        expect(refusal($verify))->toBe(__('identity::auth.code.invalid', ['count' => 2]))
            ->and(refusal($verify))->toBe(__('identity::auth.code.invalid', ['count' => 1]))
            ->and(refusal($verify))->toBe(__('identity::auth.code.locked'))
            ->and(refusal(fn () => app(VerifyLoginCode::class)->handle($this->owner, $code)))->toBe(__('identity::auth.code.expired'));
    });

    it('refuse un code expiré après 10 minutes', function (): void {
        $code = sendCode($this->owner);
        $this->travel(SendLoginCode::VALID_MINUTES * 60 + 1)->seconds();

        expect(refusal(fn () => app(VerifyLoginCode::class)->handle($this->owner, $code)))->toBe(__('identity::auth.code.expired'));
    });
});

describe('TrustDevice et TrustedDevices', function (): void {
    it('reconnaît l\'appareil 30 jours, pour cette personne seulement', function (): void {
        $manager = teamMember('gerant@example.test', Role::Manager, $this->branch);
        $token = app(TrustDevice::class)->handle($this->owner, 'Navigateur de test');
        $devices = app(TrustedDevices::class);

        expect(TrustedDevice::query()->where('token_hash', $token)->exists())->toBeFalse()
            ->and($devices->trusts($this->owner->id, $token))->toBeTrue()
            ->and($devices->trusts($manager->id, $token))->toBeFalse()
            ->and($devices->trusts($this->owner->id, 'jeton-inconnu'))->toBeFalse()
            ->and($devices->trusts($this->owner->id, null))->toBeFalse();

        $this->travel(TrustedDevices::DAYS)->days();
        $this->travel(1)->minutes();
        expect($devices->trusts($this->owner->id, $token))->toBeFalse();
    });

    it('oublie les appareils expirés à chaque nouvel appareil', function (): void {
        app(TrustDevice::class)->handle($this->owner, null);
        $this->travel(TrustedDevices::DAYS + 1)->days();
        app(TrustDevice::class)->handle($this->owner, null);

        expect(TrustedDevice::query()->where('staff_id', $this->owner->id)->count())->toBe(1);
    });
});

describe('LoginPolicy', function (): void {
    it('demande un code aux admins et aux gérants seulement', function (Role $role, bool $expected): void {
        $staff = teamMember('personne@example.test', $role, $role === Role::Director ? null : $this->branch);

        expect(app(LoginPolicy::class)->needsCode($staff))->toBe($expected);
    })->with([
        'direction' => [Role::Director, true],
        'gérant' => [Role::Manager, true],
        'accueil' => [Role::Reception, false],
        'coach' => [Role::Coach, false],
    ]);

    it('reste obligatoire pour les admins quand le réglage des gérants est coupé', function (): void {
        $manager = teamMember('gerant@example.test', Role::Manager, $this->branch);
        app(UpdateSetting::class)->handle('identity.manager_login_code', false, SettingScope::Organization);

        expect(app(LoginPolicy::class)->needsCode($manager))->toBeFalse()
            ->and(app(LoginPolicy::class)->needsCode($this->owner))->toBeTrue();
    });
});

describe('écran de connexion en deux étapes', function (): void {
    it('saute le code sur un appareil de confiance', function (): void {
        $token = app(TrustDevice::class)->handle($this->owner, null);

        Livewire::withCookie(TrustedDevices::COOKIE, $token)
            ->test(Login::class)
            ->set('email', 'owner@example.test')
            ->set('password', 'mot-de-passe-solide')
            ->call('login')
            ->assertRedirect(route('admin.home'));

        expect(auth()->id())->toBe($this->owner->id);
        Mail::assertNotSent(LoginCodeMail::class);
    });

    it('renvoie vers la connexion sans connexion en attente', function (): void {
        $this->get(route('login.code'))->assertRedirect(route('login'));
    });

    it('connecte avec le bon code et fait confiance à l\'appareil', function (): void {
        PendingLogin::start($this->owner, true);
        $code = sendCode($this->owner);

        $this->get(route('login.code'))->assertOk()->assertSee('o••••@example.test');

        Livewire::test(LoginCode::class)
            ->set('code', $code)
            ->call('verify')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.home'));

        expect(auth()->id())->toBe($this->owner->id)
            ->and(PendingLogin::staff())->toBeNull()
            ->and(TrustedDevice::query()->where('staff_id', $this->owner->id)->count())->toBe(1);
    });

    it('ne retient pas l\'appareil si on décoche la case', function (): void {
        PendingLogin::start($this->owner, false);
        $code = sendCode($this->owner);

        Livewire::test(LoginCode::class)->set('trust', false)->set('code', $code)->call('verify')->assertRedirect(route('admin.home'));

        expect(TrustedDevice::query()->count())->toBe(0);
    });

    it('signale un code faux puis propose de se reconnecter au 3e', function (): void {
        PendingLogin::start($this->owner, true);
        $code = sendCode($this->owner);
        $wrong = $code === '000000' ? '111111' : '000000';

        $component = Livewire::test(LoginCode::class);
        $component->set('code', $wrong)->call('verify')->assertHasErrors('code')->assertSet('restart', false)->assertSet('code', '');
        $component->set('code', $wrong)->call('verify')->assertSet('restart', false);
        $component->set('code', $wrong)->call('verify')->assertSet('restart', true)->assertSee(__('identity::auth.code.restart'));

        expect(auth()->check())->toBeFalse();
    });

    it('renvoie un code, une fois par minute', function (): void {
        PendingLogin::start($this->owner, true);
        sendCode($this->owner);

        $component = Livewire::test(LoginCode::class)->call('resend')->assertSet('noticeIsError', true);

        $this->travel(61)->seconds();
        $component->call('resend')->assertSet('noticeIsError', false)->assertSet('notice', __('identity::auth.code.resent'));
        Mail::assertSent(LoginCodeMail::class, 2);
    });

    it('masque l\'adresse affichée', function (): void {
        expect(LoginCode::mask('rachid@votreclub.com'))->toBe('r•••••@votreclub.com')
            ->and(LoginCode::mask('al@x.bj'))->toBe('a•@x.bj');
    });
});

describe('page de connexion', function (): void {
    it('montre la citation du Studio et change de langue à la demande', function (): void {
        $quote = app(Showcase::class)->loginQuote('fr');

        expect(app(Showcase::class)->loginImage())->toBeNull()
            ->and($quote)->toBe(__('site::site.defaults.login_quote', [], 'fr'));

        // Sans choix, la langue du navigateur ; les requêtes de test annoncent l'anglais.
        $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9')->get('/connexion')->assertOk()->assertSee(e($quote), false);

        $this->get('/connexion?lang=en')
            ->assertOk()
            ->assertSessionHas(SetGuestLocale::SESSION_KEY, 'en')
            ->assertSee(__('identity::auth.login.intro', [], 'en'))
            ->assertSee(e(app(Showcase::class)->loginQuote('en')), false);
    });
});
