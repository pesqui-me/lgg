<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\ArchiveClient;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\RestoreClient;
use App\Modules\Clients\Actions\UpdateClient;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Events\ClientsMerged;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Exceptions\PossibleDuplicates;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Models\ClientNote;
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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
});

function demoClient(string $first = 'Awa', string $last = 'Démo', ?string $phone = '+229 01 97 00 00 01', ?string $email = null, ?int $branch = null): ClientInput
{
    return new ClientInput($first, $last, $phone, $email, null, null, $branch);
}

it('nettoie les téléphones et en tire une clé de rapprochement', function (): void {
    expect(Phone::clean(' +229 01 97-00-00-01 '))->toBe('+2290197000001')
        ->and(Phone::clean('00229 97 00 00 01'))->toBe('+22997000001')
        ->and(Phone::clean(''))->toBeNull()
        ->and(Phone::key('+229 01 97 00 00 01'))->toBe(Phone::key('0197000001'))
        ->and(Phone::key('97 00 00 01'))->toBe('97000001')
        ->and(Phone::key('12'))->toBeNull();
});

it('crée une fiche avec un code unique et le préfixe réglé', function (): void {
    $first = app(RegisterClient::class)->handle(demoClient(branch: $this->branch->id));
    expect($first->code)->toBe(str_pad((string) $first->id, 6, '0', STR_PAD_LEFT))
        ->and($first->phone)->toBe('+2290197000001')
        ->and($first->home_branch_id)->toBe($this->branch->id);

    app(UpdateSetting::class)->handle('clients.code_prefix', 'lg', SettingScope::Organization);
    $second = app(RegisterClient::class)->handle(demoClient('Koffi', 'Exemple', '+229 01 60 00 00 02'));
    expect($second->code)->toBe('LG'.str_pad((string) $second->id, 6, '0', STR_PAD_LEFT));
});

it('signale un doublon probable et crée quand même sur confirmation', function (): void {
    $register = app(RegisterClient::class);
    $register->handle(demoClient(email: 'awa@example.test'));

    // Même numéro écrit autrement.
    expect(fn () => $register->handle(demoClient('Awa B.', 'Démo', '97 00 00 01')))->toThrow(PossibleDuplicates::class);
    // Même e-mail, autre casse.
    expect(fn () => $register->handle(demoClient('Autre', 'Personne', null, 'AWA@example.test')))->toThrow(PossibleDuplicates::class);

    $register->handle(demoClient('Awa B.', 'Démo', '97 00 00 01'), confirmedNotDuplicate: true);
    expect(Person::query()->count())->toBe(2);
});

it('refuse une fiche sans nom, sans contact ou avec une succursale inconnue', function (): void {
    $register = app(RegisterClient::class);
    expect(fn () => $register->handle(demoClient(' ', 'Démo')))->toThrow(ClientRefused::class)
        ->and(fn () => $register->handle(demoClient(phone: null)))->toThrow(ClientRefused::class)
        ->and(fn () => $register->handle(demoClient(email: 'pas-un-email', phone: null)))->toThrow(ClientRefused::class)
        ->and(fn () => $register->handle(demoClient(branch: 999)))->toThrow(ClientRefused::class);
});

it('modifie une fiche sans toucher au code', function (): void {
    $person = app(RegisterClient::class)->handle(demoClient());
    $code = $person->code;
    app(UpdateClient::class)->handle($person, new ClientInput('Awa', 'Démo-Exemple', '+229 01 97 00 00 09', 'awa@example.test', CarbonImmutable::parse('1990-05-04'), null, $this->other->id));

    $person->refresh();
    expect($person->code)->toBe($code)
        ->and($person->last_name)->toBe('Démo-Exemple')
        ->and($person->birth_date?->toDateString())->toBe('1990-05-04')
        ->and($person->home_branch_id)->toBe($this->other->id);
});

it('fusionne un doublon : informations reprises, doublon archivé, événement émis', function (): void {
    Event::fake([ClientsMerged::class]);
    $register = app(RegisterClient::class);
    $kept = $register->handle(demoClient(phone: '+229 01 97 00 00 01'));
    $removed = $register->handle(new ClientInput('Awa', 'Démo', null, 'awa@example.test', CarbonImmutable::parse('1992-01-02'), null, null, 'Préfère le matin'), confirmedNotDuplicate: true);

    app(MergeClients::class)->handle($kept, $removed);

    $kept->refresh();
    expect($kept->email)->toBe('awa@example.test')
        ->and($kept->birth_date?->toDateString())->toBe('1992-01-02')
        ->and($kept->notes)->toBeNull()
        // La remarque saisie à l'inscription du doublon est une note du journal : elle suit la fiche gardée.
        ->and(ClientNote::query()->where('person_id', $kept->id)->pluck('body')->all())->toBe(['Préfère le matin'])
        ->and(Person::query()->count())->toBe(1)
        ->and(Person::withTrashed()->find($removed->id)?->merged_into_id)->toBe($kept->id);
    Event::assertDispatched(ClientsMerged::class, fn (ClientsMerged $e): bool => $e->keptId === $kept->id && $e->removedId === $removed->id);

    // Le code du doublon mène désormais à la fiche gardée.
    expect(app(Clients::class)->find((string) $removed->code)?->id)->toBe($kept->id)
        ->and(fn () => app(MergeClients::class)->handle($kept, $kept))->toThrow(ClientRefused::class)
        ->and(fn () => app(RestoreClient::class)->handle(Person::withTrashed()->findOrFail($removed->id)))->toThrow(ClientRefused::class);
});

it('archive, restaure et retrouve un client par code, nom, téléphone ou e-mail', function (): void {
    $person = app(RegisterClient::class)->handle(demoClient(email: 'awa@example.test'));
    $clients = app(Clients::class);

    expect($clients->search('awa démo'))->toHaveCount(1)
        ->and($clients->search('Démo Awa'))->toHaveCount(1)
        ->and($clients->search('97 00 00 01'))->toHaveCount(1)
        ->and($clients->search('AWA@EXAMPLE'))->toHaveCount(1)
        ->and($clients->search((string) $person->code))->toHaveCount(1)
        ->and($clients->search('inconnu'))->toHaveCount(0);

    app(ArchiveClient::class)->handle($person);
    expect($clients->search('awa'))->toHaveCount(0)
        ->and($clients->find((string) $person->code))->toBeNull();
    app(RestoreClient::class)->handle($person);
    expect($clients->find((string) $person->code)?->name)->toBe('Awa Démo');
});

it('laisse l\'accueil créer des fiches mais réserve la fusion à la direction et au gérant', function (): void {
    $reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    $manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($reception)->test(ClientForm::class)
        ->set('firstName', 'Awa')->set('lastName', 'Démo')->set('phone', '+229 01 97 00 00 01')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();
    $person = Person::query()->firstOrFail();

    // Deuxième saisie du même client : alerte, puis création confirmée.
    Livewire::actingAs($reception)->test(ClientForm::class)
        ->set('firstName', 'Awa')->set('lastName', 'Démo')->set('phone', '0197000001')
        ->call('save')
        ->assertSet('duplicates.0.code', $person->code)
        ->call('createAnyway')
        ->assertRedirect();
    $double = Person::query()->latest('id')->firstOrFail();

    Livewire::actingAs($reception)->test(ClientForm::class, ['client' => $person->public_id])
        ->set('mergeCode', (string) $double->code)->call('merge')->assertForbidden();
    Livewire::actingAs($manager)->test(ClientForm::class, ['client' => $person->public_id])
        ->set('mergeCode', (string) $double->code)->call('merge')->assertHasNoErrors();
    expect(Person::query()->count())->toBe(1);

    Livewire::actingAs($coach)->test(ClientList::class)->assertOk()->assertSee('Awa Démo');
    Livewire::actingAs($coach)->test(ClientForm::class)->assertForbidden();
});

it('cherche dans la liste des clients', function (): void {
    $owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    app(RegisterClient::class)->handle(demoClient());
    app(RegisterClient::class)->handle(demoClient('Koffi', 'Exemple', '+229 01 60 00 00 02'));

    Livewire::actingAs($owner)->test(ClientList::class)
        ->assertSee('Awa Démo')->assertSee('Koffi Exemple')
        ->set('search', 'koffi')
        ->assertSee('Koffi Exemple')->assertDontSee('Awa Démo');
});
