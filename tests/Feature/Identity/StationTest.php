<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\DeclareStation;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Actions\OpenStation;
use App\Modules\Identity\Actions\ResetStationPin;
use App\Modules\Identity\Actions\RevokeStation;
use App\Modules\Identity\Actions\SetStationPin;
use App\Modules\Identity\Actions\SuspendStaff;
use App\Modules\Identity\Actions\UnlockStationProfile;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Identity\Exceptions\StationRefused;
use App\Modules\Identity\Http\Middleware\EnforceStation;
use App\Modules\Identity\Http\StationSession;
use App\Modules\Identity\Livewire\Account;
use App\Modules\Identity\Livewire\StationLock;
use App\Modules\Identity\Livewire\Stations;
use App\Modules\Identity\Models\Staff;
use App\Modules\Identity\Models\Station;
use App\Modules\Identity\Queries\StationDevices;
use App\Modules\Identity\Queries\StationLocks;
use App\Modules\Identity\Queries\StationTeam;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Support\Branches\BranchContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Mail::fake();
    useLicence(['max_branches' => 2]);
    $create = app(CreateBranch::class);
    $this->branchA = $create->handle(new NewBranch('A', 'Club Démo A', 'Africa/Porto-Novo'))->id;
    $this->branchB = $create->handle(new NewBranch('B', 'Club Démo B', 'Africa/Porto-Novo'))->id;
    $this->owner = stationMember('owner@example.test', Role::Owner, null);
    $this->manager = stationMember('gerant@example.test', Role::Manager, $this->branchA);
    $this->reception = stationMember('accueil@example.test', Role::Reception, $this->branchA, '2580');
    $this->declared = app(DeclareStation::class)->handle($this->owner, $this->branchA, 'Accueil A');
    $this->station = $this->declared->station;
});

function stationMember(string $email, Role $role, ?int $branchId, ?string $pin = null): Staff
{
    $staff = app(InviteStaff::class)->handle(new NewStaff('Personne Démo', $email, $role, $branchId));
    $staff->forceFill(['password' => 'mot-de-passe-solide', 'station_pin' => $pin, 'station_pin_set_at' => $pin === null ? null : now()])->save();

    return $staff->refresh();
}

function stationRefusal(Closure $call): ?string
{
    try {
        $call();
    } catch (StationRefused $e) {
        return $e->reason;
    }

    return null;
}

describe('SetStationPin', function (): void {
    it('accepte 4 à 6 chiffres et ne garde que l\'empreinte', function (): void {
        app(SetStationPin::class)->handle($this->manager, '4826');
        $this->manager->refresh();

        expect($this->manager->station_pin)->not->toBe('4826')
            ->and(password_verify('4826', (string) $this->manager->station_pin))->toBeTrue()
            ->and($this->manager->station_pin_set_at)->not->toBeNull();
    });

    it('refuse les codes trop faciles ou mal formés', function (string $pin): void {
        expect(stationRefusal(fn () => app(SetStationPin::class)->handle($this->manager, $pin)))->toBe('weak_pin');
    })->with(['1111', '1234', '9876', '123456', '123', '1234567', 'abcd', '12 34']);

    it('demande l\'ancien code pour le changer', function (): void {
        $set = app(SetStationPin::class);

        expect(stationRefusal(fn () => $set->handle($this->reception, '4826')))->toBe('current_pin')
            ->and(stationRefusal(fn () => $set->handle($this->reception, '4826', '0000')))->toBe('current_pin')
            ->and(stationRefusal(fn () => $set->handle($this->reception, '4826', '2580')))->toBeNull();
    });
});

describe('DeclareStation et RevokeStation', function (): void {
    it('déclare un poste pour un admin et ne garde que l\'empreinte du jeton', function (): void {
        expect($this->declared->token)->toHaveLength(48)
            ->and($this->station->token_hash)->toBe(StationDevices::fingerprint($this->declared->token))
            ->and(app(StationDevices::class)->find($this->declared->token)?->id)->toBe($this->station->id);
    });

    it('refuse un gérant, une succursale inconnue et un nom vide', function (): void {
        $declare = app(DeclareStation::class);

        expect(stationRefusal(fn () => $declare->handle($this->manager, $this->branchA, 'Accueil')))->toBe('not_allowed')
            ->and(stationRefusal(fn () => $declare->handle($this->owner, 999, 'Accueil')))->toBe('unknown_branch')
            ->and(stationRefusal(fn () => $declare->handle($this->owner, $this->branchA, '  ')))->toBe('name');
    });

    it('retire un poste : son jeton ne vaut plus rien', function (): void {
        expect(stationRefusal(fn () => app(RevokeStation::class)->handle($this->manager, $this->station)))->toBe('not_allowed');

        app(RevokeStation::class)->handle($this->owner, $this->station);

        expect(app(StationDevices::class)->find($this->declared->token))->toBeNull();
    });
});

describe('OpenStation', function (): void {
    it('ouvre avec le bon code et retient la dernière personne', function (): void {
        $staff = app(OpenStation::class)->handle($this->station, $this->reception->id, '2580');

        expect($staff->id)->toBe($this->reception->id)
            ->and($this->station->refresh()->last_staff_id)->toBe($this->reception->id);
    });

    it('bloque la personne 5 minutes sur ce poste après 5 codes faux', function (): void {
        $open = fn (string $pin) => fn () => app(OpenStation::class)->handle($this->station, $this->reception->id, $pin);

        foreach (range(1, 4) as $ignored) {
            expect(stationRefusal($open('0000')))->toBe('wrong_pin');
        }
        expect(stationRefusal($open('0000')))->toBe('locked')
            ->and(stationRefusal($open('2580')))->toBe('locked');

        $this->travel(StationLocks::LOCK_SECONDS + 1)->seconds();
        expect(stationRefusal($open('2580')))->toBeNull();
    });

    it('refuse une personne d\'une autre succursale, sans code ou suspendue, et un poste retiré', function (): void {
        $other = stationMember('autre@example.test', Role::Reception, $this->branchB, '2580');
        $open = app(OpenStation::class);

        expect(stationRefusal(fn () => $open->handle($this->station, $other->id, '2580')))->toBe('not_in_team')
            ->and(stationRefusal(fn () => $open->handle($this->station, $this->manager->id, '2580')))->toBe('not_in_team');

        app(SuspendStaff::class)->handle($this->reception, $this->owner);
        expect(stationRefusal(fn () => $open->handle($this->station, $this->reception->id, '2580')))->toBe('not_in_team');

        app(RevokeStation::class)->handle($this->owner, $this->station);
        expect(stationRefusal(fn () => $open->handle($this->station->refresh(), $this->reception->id, '2580')))->toBe('revoked');
    });
});

describe('déblocage et effacement par le gérant', function (): void {
    it('débloque tout de suite la personne', function (): void {
        $locks = app(StationLocks::class);
        foreach (range(1, 5) as $ignored) {
            $locks->hit($this->station->id, $this->reception->id);
        }
        expect($locks->isLockedAnywhere($this->reception))->toBeTrue();

        app(UnlockStationProfile::class)->handle($this->manager, $this->reception);

        expect($locks->isLockedAnywhere($this->reception))->toBeFalse();
    });

    it('efface le code de son équipe seulement', function (): void {
        $otherManager = stationMember('gerant2@example.test', Role::Manager, $this->branchA, '4826');
        $otherBranch = stationMember('autre@example.test', Role::Reception, $this->branchB, '4826');
        $reset = app(ResetStationPin::class);

        expect(stationRefusal(fn () => $reset->handle($this->manager, $otherManager)))->toBe('not_allowed')
            ->and(stationRefusal(fn () => $reset->handle($this->manager, $otherBranch)))->toBe('not_allowed')
            ->and(stationRefusal(fn () => $reset->handle($this->reception, $this->manager)))->toBe('not_allowed')
            ->and(stationRefusal(fn () => app(UnlockStationProfile::class)->handle($this->manager, $otherBranch)))->toBe('not_allowed')
            ->and(stationRefusal(fn () => $reset->handle($this->manager, $this->reception)))->toBeNull()
            ->and($this->reception->refresh()->station_pin)->toBeNull()
            ->and(stationRefusal(fn () => $reset->handle($this->owner, $otherManager)))->toBeNull();
    });
});

describe('StationTeam', function (): void {
    it('montre l\'équipe de la succursale qui a un code, la dernière personne en premier', function (): void {
        $second = stationMember('caisse@example.test', Role::Cashier, $this->branchA, '4826');
        $second->forceFill(['name' => 'Bertin Kpadé'])->save();
        stationMember('autre@example.test', Role::Reception, $this->branchB, '2580');
        $this->station->forceFill(['last_staff_id' => $second->id])->save();

        $members = app(StationTeam::class)->members($this->station->refresh());

        expect(array_map(fn ($m) => $m->id, $members))->toBe([$second->id, $this->reception->id])
            ->and($members[0]->isLast)->toBeTrue()
            ->and($members[0]->shortName)->toBe('Bertin K.')
            ->and($members[0]->initials)->toBe('BK');
    });
});

describe('écran verrouillé du poste', function (): void {
    it('renvoie vers la connexion un appareil qui n\'est pas un poste', function (): void {
        $this->get(route('station.lock'))->assertRedirect(route('login'));
    });

    it('montre l\'équipe et ouvre la session avec le bon code', function (): void {
        $this->withCookie(StationDevices::COOKIE, $this->declared->token)
            ->get(route('station.lock'))
            ->assertOk()
            ->assertSee(__('identity::station.lock.title'));

        Livewire::withCookie(StationDevices::COOKIE, $this->declared->token)
            ->test(StationLock::class)
            ->call('pick', $this->reception->id)
            ->assertSet('picked', $this->reception->id)
            ->call('open', '0000')
            ->assertHasErrors('pin')
            ->call('open', '2580')
            ->assertRedirect(route('admin.home'));

        expect(auth()->id())->toBe($this->reception->id)
            ->and(StationSession::id())->toBe($this->station->id);
    });

    it('ignore une personne qui n\'est pas dans l\'équipe du poste', function (): void {
        Livewire::withCookie(StationDevices::COOKIE, $this->declared->token)
            ->test(StationLock::class)
            ->call('pick', $this->owner->id)
            ->assertSet('picked', null);
    });
});

describe('session ouverte sur un poste', function (): void {
    beforeEach(function (): void {
        $this->actingAs($this->manager)->withSession(['identity.station' => $this->station->id, 'identity.station_seen' => now()->getTimestamp()]);
    });

    it('reste sur la succursale du poste et ne donne que l\'accueil et la caisse', function (): void {
        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->get('/admin')->assertOk()
            ->assertSee(__('identity::station.shell.lock'));

        expect(app(BranchContext::class)->id())->toBe($this->branchA)
            ->and(Gate::allows('sales.sell'))->toBeTrue()
            ->and(Gate::allows('organization.manage_branch_settings'))->toBeFalse()
            ->and(Gate::allows('catalog.manage_branch_prices'))->toBeFalse();

        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->get(route('settings.index'))->assertForbidden();
    });

    it('se verrouille après 5 minutes sans activité', function (): void {
        $this->travel(5)->minutes();

        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->get('/admin')
            ->assertRedirect(route('station.lock'))
            ->assertSessionHas(StationSession::LOCKED_IDLE, true);
        $this->assertGuest();
    });

    it('croit le navigateur sur l\'inactivité : un rafraîchissement automatique ne garde pas le poste ouvert', function (): void {
        $this->withCookie(StationDevices::COOKIE, $this->declared->token)
            ->withHeader(EnforceStation::IDLE_HEADER, '30')
            ->get('/admin')->assertOk();

        $this->withCookie(StationDevices::COOKIE, $this->declared->token)
            ->withHeader(EnforceStation::IDLE_HEADER, '300')
            ->get('/admin')->assertRedirect(route('station.lock'));
        $this->assertGuest();
    });

    it('ferme la session si le poste est retiré', function (): void {
        app(RevokeStation::class)->handle($this->owner, $this->station);

        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->get('/admin')->assertRedirect(route('login'));
        $this->assertGuest();
    });

    it('verrouille au lieu de déconnecter', function (): void {
        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->post(route('logout'))
            ->assertRedirect(route('station.lock'))
            ->assertSessionHas(StationSession::LOCKED_IDLE, false);
        $this->assertGuest();
    });

    it('dit sur l\'écran verrouillé si le verrou vient de l\'inactivité ou d\'un geste', function (): void {
        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->post(route('station.lock_now'), ['idle' => '1'])
            ->assertRedirect(route('station.lock'));

        // Fin de phrase propre au verrou par inactivité (« … after 5 minutes without activity. »).
        $idle = Str::after(__('identity::station.lock.locked_idle', ['time' => '@', 'minutes' => 5], 'en'), '@');

        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->get(route('station.lock'))
            ->assertOk()->assertSee($idle);

        $this->actingAs($this->manager)->withSession(['identity.station' => $this->station->id, 'identity.station_seen' => now()->getTimestamp()]);
        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->post(route('station.lock_now'));

        $this->withCookie(StationDevices::COOKIE, $this->declared->token)->get(route('station.lock'))
            ->assertOk()->assertDontSee($idle);
    });
});

it('applique les règles du poste à une connexion par e-mail sur l\'appareil', function (): void {
    $this->actingAs($this->manager)
        ->withCookie(StationDevices::COOKIE, $this->declared->token)
        ->get('/admin')->assertOk();

    expect(StationSession::id())->toBe($this->station->id)
        ->and(Gate::allows('organization.manage_branch_settings'))->toBeFalse();
});

describe('page Postes d\'accueil', function (): void {
    it('est ouverte aux admins et aux gérants, pas à l\'accueil', function (): void {
        $this->actingAs($this->owner)->get(route('stations.index'))->assertOk()->assertSee('Accueil A')->assertSee(__('identity::station.admin.declare'));
        $this->actingAs($this->manager)->get(route('stations.index'))->assertOk()->assertDontSee(__('identity::station.admin.declare'));
        $this->actingAs($this->reception)->get(route('stations.index'))->assertForbidden();
    });

    it('fait de l\'appareil un poste et affiche son écran verrouillé', function (): void {
        Livewire::actingAs($this->owner)
            ->test(Stations::class)
            ->set('branchId', (string) $this->branchA)
            ->set('name', 'Accueil bis')
            ->call('declare')
            ->assertRedirect(route('station.lock'));

        $this->assertGuest();
        expect(Station::query()->where('name', 'Accueil bis')->exists())->toBeTrue();
    });

    it('laisse le gérant débloquer et effacer un code', function (): void {
        app(BranchContext::class)->set($this->branchA);

        Livewire::actingAs($this->manager)
            ->test(Stations::class)
            ->assertSee('Personne Démo')
            ->call('resetPin', $this->reception->public_id)
            ->assertSet('notice', __('identity::station.admin.reset_done', ['name' => 'Personne Démo']));

        expect($this->reception->refresh()->station_pin)->toBeNull();
    });
});

describe('Mon compte', function (): void {
    it('laisse chacun choisir son code de poste', function (): void {
        $this->actingAs($this->manager)->get(route('account.show', ['bienvenue' => 1]))->assertOk()
            ->assertSee(__('identity::station.account.welcome'));

        Livewire::actingAs($this->manager)
            ->test(Account::class)
            ->set('newPin', '4826')
            ->set('confirmPin', '4820')
            ->call('savePin')
            ->assertHasErrors('confirmPin')
            ->set('confirmPin', '4826')
            ->call('savePin')
            ->assertHasNoErrors()
            ->assertSet('saved', true);

        expect(password_verify('4826', (string) $this->manager->refresh()->station_pin))->toBeTrue();
    });

    it('demande le code actuel pour le changer', function (): void {
        Livewire::actingAs($this->reception)
            ->test(Account::class)
            ->set('currentPin', '0000')
            ->set('newPin', '4826')
            ->set('confirmPin', '4826')
            ->call('savePin')
            ->assertHasErrors('currentPin');
    });
});
