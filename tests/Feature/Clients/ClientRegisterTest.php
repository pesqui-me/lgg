<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\UpdateClient;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Enums\ClientSource;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientRegister;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Support\Phone;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Branches\BranchContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 1]);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);
});

it('inscrit un client avec son nom, son téléphone et sa photo, puis ouvre sa fiche', function (): void {
    $component = Livewire::actingAs($this->reception)->test(ClientRegister::class)
        ->set('firstName', 'Awa')->set('lastName', 'Démo')->set('phone', '+229 01 97 00 00 01')
        ->set('photo', UploadedFile::fake()->image('photo.jpg', 800, 800))
        ->call('create')
        ->assertHasNoErrors();

    $person = Person::query()->firstOrFail();
    $component->assertRedirect(route('clients.show', $person->public_id));
    expect($person->code)->not->toBeNull()
        ->and($person->home_branch_id)->toBe($this->branch->id)
        ->and($person->created_by)->toBe($this->reception->id)
        ->and($person->photo_path)->not->toBeNull();
    Storage::disk('local')->assertExists((string) $person->photo_path);
});

it('enchaîne sur la vente avec « Créer et vendre »', function (): void {
    Livewire::actingAs($this->reception)->test(ClientRegister::class)
        ->assertSee('Créer et vendre')
        ->set('firstName', 'Koffi')->set('lastName', 'Exemple')->set('phone', '01 60 00 00 02')
        ->call('createAndSell')
        ->assertRedirect(route('sales.create', ['client' => Person::query()->firstOrFail()->code]));
});

it('montre la fiche qui ressemble dès le téléphone, et ne crée qu\'une fois écartée', function (): void {
    $awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));

    $component = Livewire::actingAs($this->reception)->test(ClientRegister::class)
        ->set('firstName', 'Awa')->set('lastName', 'Démo')->set('phone', '97 00 00 01')
        ->assertSee('Ce numéro est déjà celui de Awa Démo')
        ->assertSee((string) $awa->code)
        ->call('create')
        ->assertHasErrors('phone');
    expect(Person::query()->count())->toBe(1);

    $component->call('notThem', $awa->id)
        ->assertDontSee('Ce numéro est déjà celui de Awa Démo')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect();
    expect(Person::query()->count())->toBe(2);
});

it('ajoute l\'indicatif réglé et garde les informations « plus tard »', function (): void {
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    $sponsor = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Parrain', '+229 01 60 00 00 09'));

    Livewire::actingAs($this->reception)->test(ClientRegister::class)
        ->assertSee('+229')
        ->set('firstName', 'Mariam')->set('lastName', 'Exemple')->set('phone', '01 66 00 00 03')
        ->assertSee('Enregistré comme +229 01 66 00 00 03')
        ->set('email', 'mariam@example.test')
        ->set('birthDate', '1994-05-12')
        ->set('emergencyName', 'Fiacre Exemple')->set('emergencyPhone', '01 97 22 41 10')
        ->set('source', 'friend')
        ->set('referrerSearch', 'parrain')
        ->assertSee('Koffi Parrain')
        ->call('pickReferrer', $sponsor->id)
        ->call('create')
        ->assertHasNoErrors();

    $person = Person::query()->where('first_name', 'Mariam')->firstOrFail();
    expect($person->phone)->toBe('+2290166000003')
        ->and($person->email)->toBe('mariam@example.test')
        ->and($person->birth_date?->toDateString())->toBe('1994-05-12')
        ->and($person->emergency_name)->toBe('Fiacre Exemple')
        ->and($person->emergency_phone)->toBe('+2290197224110')
        ->and($person->source)->toBe(ClientSource::Friend)
        ->and($person->referrer_id)->toBe($sponsor->id);

    // La fiche existante garde ces informations quand on la modifie.
    Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $person->public_id])
        ->set('lastName', 'Exemple-Dossou')->call('save')->assertHasNoErrors();
    expect($person->fresh()?->emergency_name)->toBe('Fiacre Exemple')
        ->and($person->fresh()?->referrer_id)->toBe($sponsor->id);
});

it('refuse un parrain inconnu, fusionné ou soi-même', function (): void {
    $register = app(RegisterClient::class);
    expect(fn () => $register->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01', referrerId: 999)))
        ->toThrow(ClientRefused::class, 'parrain');

    $awa = $register->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
    expect(fn () => app(UpdateClient::class)->handle($awa, new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01', referrerId: $awa->id)))
        ->toThrow(ClientRefused::class, 'parrain');
});

it('reprend le nom tapé dans la barre de commande, et reste fermé au coach', function (): void {
    Livewire::withQueryParams(['q' => 'koffi Mensah'])->actingAs($this->reception)->test(ClientRegister::class)
        ->assertSet('firstName', 'Koffi')->assertSet('lastName', 'Mensah');
    Livewire::withQueryParams(['q' => '97 00 00 12'])->actingAs($this->reception)->test(ClientRegister::class)
        ->assertSet('phone', '97 00 00 12');

    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    Livewire::actingAs($coach)->test(ClientRegister::class)->assertForbidden();
});

it('ajoute l\'indicatif et met le numéro en paires pour l\'affichage', function (): void {
    expect(Phone::withPrefix('01 97 00 00 01', '+229'))->toBe('+2290197000001')
        ->and(Phone::withPrefix('+33 6 12 34 56 78', '+229'))->toBe('+33612345678')
        ->and(Phone::withPrefix('0033 6 12 34 56 78', '+229'))->toBe('+33612345678')
        ->and(Phone::withPrefix('97 00 00 01', ''))->toBe('97000001')
        ->and(Phone::display('+2290197000001', '+229'))->toBe('+229 01 97 00 00 01')
        ->and(Phone::display('97000001'))->toBe('97 00 00 01')
        ->and(Phone::display('+229 01 96 48 02 48', '229'))->toBe('+229 01 96 48 02 48');
});
