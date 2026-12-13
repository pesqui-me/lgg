<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\SuspendStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Http\Middleware\SetBranchContext;
use App\Modules\Identity\Http\PendingLogin;
use App\Modules\Identity\Livewire\AcceptInvitationPage;
use App\Modules\Identity\Livewire\BranchSwitcher;
use App\Modules\Identity\Livewire\ForgotPassword;
use App\Modules\Identity\Livewire\Login;
use App\Modules\Identity\Mail\InvitationMail;
use App\Modules\Identity\Mail\LoginCodeMail;
use App\Modules\Identity\Models\Staff;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    $create = app(CreateBranch::class);
    $this->branchA = $create->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = $create->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
    $this->owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $this->owner->forceFill(['password' => 'mot-de-passe-solide'])->save();
});

function staffWithPassword(string $email, Role $role, ?int $branchId): Staff
{
    $staff = app(InviteStaff::class)->handle(new NewStaff('Personne Démo', $email, $role, $branchId));
    $staff->forceFill(['password' => 'mot-de-passe-solide'])->save();

    return $staff;
}

it('affiche la page de connexion et renvoie les invités vers elle', function (): void {
    $this->get('/connexion')->assertOk()->assertSee(__('identity::auth.login.title'));
    $this->get('/admin')->assertRedirect('/connexion');
    $this->get('/admin/notifications')->assertRedirect('/connexion');
});

it('connecte directement l\'accueil et l\'envoie vers la gestion', function (): void {
    $reception = staffWithPassword('accueil@example.test', Role::Reception, $this->branchA);

    Livewire::test(Login::class)
        ->set('email', 'ACCUEIL@example.test')
        ->set('password', 'mot-de-passe-solide')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.home'));

    expect(auth()->id())->toBe($reception->id);
    Mail::assertNotSent(LoginCodeMail::class);
});

it('demande un code e-mail au propriétaire sur un nouvel appareil', function (): void {
    Livewire::test(Login::class)
        ->set('email', 'OWNER@example.test')
        ->set('password', 'mot-de-passe-solide')
        ->call('login')
        ->assertHasNoErrors()
        ->assertRedirect(route('login.code'));

    expect(auth()->check())->toBeFalse()
        ->and(PendingLogin::staff()?->id)->toBe($this->owner->id);
    Mail::assertSent(LoginCodeMail::class, fn (LoginCodeMail $mail): bool => $mail->hasTo('owner@example.test'));
});

it('refuse un mauvais mot de passe puis bloque après 5 essais', function (): void {
    $component = Livewire::test(Login::class)->set('email', 'owner@example.test');

    foreach (range(1, 5) as $ignored) {
        $component->set('password', 'faux')->call('login')->assertHasErrors('email');
    }

    $component->set('password', 'mot-de-passe-solide')->call('login')->assertHasErrors('email');
    expect(auth()->check())->toBeFalse();
});

it('refuse un compte suspendu', function (): void {
    $manager = staffWithPassword('gerant@example.test', Role::Manager, $this->branchA);
    app(SuspendStaff::class)->handle($manager, $this->owner);

    Livewire::test(Login::class)
        ->set('email', 'gerant@example.test')
        ->set('password', 'mot-de-passe-solide')
        ->call('login')
        ->assertHasErrors('email');

    expect(auth()->check())->toBeFalse();
});

it('envoie le lien d\'invitation et laisse choisir son mot de passe', function (): void {
    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branchA));
    Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->hasTo('coach@example.test'));

    $token = Password::broker('invitations')->createToken($coach);

    $this->get(route('invitation.show', ['token' => $token, 'email' => 'coach@example.test']))->assertOk();

    Livewire::withQueryParams(['email' => 'coach@example.test'])
        ->test(AcceptInvitationPage::class, ['token' => $token])
        ->set('password', 'un-mot-de-passe-long')
        ->set('password_confirmation', 'un-mot-de-passe-long')
        ->call('accept')
        ->assertHasNoErrors()
        // Premier jour : une personne d'une succursale choisit d'abord son code de poste.
        ->assertRedirect(route('account.show', ['bienvenue' => 1]));

    expect(auth()->id())->toBe($coach->id);
});

it('refuse un lien d\'invitation invalide', function (): void {
    app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branchA));

    Livewire::withQueryParams(['email' => 'coach@example.test'])
        ->test(AcceptInvitationPage::class, ['token' => 'jeton-faux'])
        ->set('password', 'un-mot-de-passe-long')
        ->set('password_confirmation', 'un-mot-de-passe-long')
        ->call('accept')
        ->assertHasErrors('password');

    expect(auth()->check())->toBeFalse();
});

it('fixe la succursale du gérant et ignore une succursale qu\'il ne voit pas', function (): void {
    $manager = staffWithPassword('gerant@example.test', Role::Manager, $this->branchA);

    $this->actingAs($manager)
        ->withSession([SetBranchContext::SESSION_KEY => $this->branchB])
        ->get('/admin')
        ->assertOk()
        ->assertSessionHas(SetBranchContext::SESSION_KEY, $this->branchA);

    expect(app(BranchContext::class)->id())->toBe($this->branchA);
});

it('donne la vue consolidée au propriétaire, ou la succursale choisie', function (): void {
    $this->actingAs($this->owner)->get('/admin')->assertOk()->assertSee('Club Démo B');
    expect(app(BranchContext::class)->id())->toBeNull();

    Livewire::actingAs($this->owner)->test(BranchSwitcher::class)
        ->set('selected', (string) $this->branchB)
        ->assertRedirect();

    expect(session(SetBranchContext::SESSION_KEY))->toBe($this->branchB);
});

it('déconnecte un compte suspendu à la requête suivante', function (): void {
    $manager = staffWithPassword('gerant@example.test', Role::Manager, $this->branchA);
    app(SuspendStaff::class)->handle($manager, $this->owner);

    $this->actingAs($manager->refresh())->get('/admin')->assertRedirect('/connexion');
    $this->assertGuest();
});

it('déconnecte sur demande', function (): void {
    $this->actingAs($this->owner)->post('/deconnexion')->assertRedirect('/connexion');
    $this->assertGuest();
});

it('envoie un lien « mot de passe oublié » sans dire si le compte existe', function (): void {
    Livewire::test(ForgotPassword::class)->set('email', 'Owner@example.test')->call('send')->assertSet('sent', true);
    Mail::assertSent(InvitationMail::class, fn (InvitationMail $mail): bool => $mail->reset && $mail->hasTo('owner@example.test') && str_contains($mail->url, 'oubli=1'));

    Mail::fake();
    Livewire::test(ForgotPassword::class)->set('email', 'inconnu@example.test')->call('send')->assertSet('sent', true);
    Mail::assertNothingSent();
});

it('limite les demandes de lien à 3 par heure', function (): void {
    $component = Livewire::test(ForgotPassword::class)->set('email', 'owner@example.test');
    foreach (range(1, 3) as $ignored) {
        $component->call('send')->assertHasNoErrors();
    }
    $component->call('send')->assertHasErrors('email');
});

it('affiche la page « mot de passe oublié » et le lien depuis la connexion', function (): void {
    $this->get('/connexion')->assertSee(route('password.request'));
    $this->get('/mot-de-passe-oublie')->assertOk()->assertSee(__('identity::auth.forgot.title'));
});
