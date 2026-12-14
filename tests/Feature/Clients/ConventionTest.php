<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\AdoptNameSuffix;
use App\Modules\Clients\Actions\ArchiveConvention;
use App\Modules\Clients\Actions\ArchiveTag;
use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Actions\SaveTag;
use App\Modules\Clients\Actions\SetClientTags;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientGroupsPanel;
use App\Modules\Clients\Livewire\ClientGroupsSettings;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Livewire\ClientRegister;
use App\Modules\Clients\Models\Convention;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\Tag;
use App\Modules\Clients\Queries\ClientDirectory;
use App\Modules\Clients\Queries\ClientGroups;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Branches\BranchContext;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 1]);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);
});

function conventionJustice(string $badge = 'MJ', bool $asksReference = true): Convention
{
    return app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', $badge, '#1D5FC4', $asksReference));
}

function conventionMember(string $first = 'Awa', string $last = 'Démo', string $phone = '+229 01 97 00 00 01'): Person
{
    return app(RegisterClient::class)->handle(new ClientInput($first, $last, $phone));
}

describe('conventions', function (): void {
    it('enregistre une convention, couleur en minuscules, et refuse un nom déjà pris', function (): void {
        $mj = conventionJustice();

        expect($mj->name->in())->toBe('Ministère de la Justice')
            ->and($mj->badge)->toBe('MJ')
            ->and($mj->color)->toBe('#1d5fc4')
            ->and($mj->asks_reference)->toBeTrue()
            ->and($mj->public_id)->not->toBeEmpty();

        expect(fn () => app(SaveConvention::class)->handle(new ConventionInput('ministère de la justice ', 'MJ2', '#0f7c86', false)))
            ->toThrow(ClientRefused::class, __('clients::clients.errors.convention_exists'));

        $renamed = app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', 'JUST', '#0f7c86', false), $mj);
        expect($renamed->id)->toBe($mj->id)->and($renamed->badge)->toBe('JUST')->and(Convention::query()->count())->toBe(1);
    });

    it('refuse un nom vide, un badge vide ou une couleur qui n\'en est pas une', function (string $name, string $badge, string $color, string $reason): void {
        expect(fn () => app(SaveConvention::class)->handle(new ConventionInput($name, $badge, $color, false)))
            ->toThrow(ClientRefused::class, __('clients::clients.errors.'.$reason));
    })->with([
        'nom vide' => ['  ', 'MJ', '#1d5fc4', 'convention_name_required'],
        'badge vide' => ['Ministère', ' ', '#1d5fc4', 'convention_badge_required'],
        'couleur' => ['Ministère', 'MJ', 'bleu', 'convention_color_invalid'],
    ]);

    it('termine une convention, puis refuse de la reprendre si une autre porte son nom', function (): void {
        $mj = conventionJustice();
        app(ArchiveConvention::class)->handle($mj);
        expect($mj->refresh()->isArchived())->toBeTrue()
            ->and(app(ClientGroups::class)->conventions())->toHaveCount(0);

        $again = conventionJustice('MJ2');
        expect(fn () => app(ArchiveConvention::class)->handle($mj->refresh(), false))
            ->toThrow(ClientRefused::class, __('clients::clients.errors.convention_exists'));

        app(ArchiveConvention::class)->handle($again);
        app(ArchiveConvention::class)->handle($mj->refresh(), false);
        expect($mj->refresh()->isArchived())->toBeFalse();
    });

    it('rattache un client avec son matricule, et le détache en effaçant le matricule', function (): void {
        $mj = conventionJustice();
        $awa = conventionMember();

        app(AssignConvention::class)->handle($awa, $mj, '  MJ-4521 ');
        expect($awa->refresh()->convention_id)->toBe($mj->id)->and($awa->convention_ref)->toBe('MJ-4521');

        app(AssignConvention::class)->handle($awa, null, 'ignoré');
        expect($awa->refresh()->convention_id)->toBeNull()->and($awa->convention_ref)->toBeNull();

        expect(fn () => app(AssignConvention::class)->handle($awa, $mj, str_repeat('9', 41)))
            ->toThrow(ClientRefused::class, __('clients::clients.errors.convention_reference_too_long'));
    });

    it('n\'ajoute personne à une convention terminée, mais laisse ses membres en place', function (): void {
        $mj = conventionJustice();
        $awa = conventionMember();
        $koffi = conventionMember('Koffi', 'Exemple', '+229 01 97 00 00 02');
        app(AssignConvention::class)->handle($awa, $mj, 'A1');
        app(ArchiveConvention::class)->handle($mj);

        expect(fn () => app(AssignConvention::class)->handle($koffi, $mj->refresh()))
            ->toThrow(ClientRefused::class, __('clients::clients.errors.convention_archived'));

        app(AssignConvention::class)->handle($awa->refresh(), $mj, 'A2');
        expect($awa->refresh()->convention_ref)->toBe('A2')
            ->and(ClientDirectory::badge($awa->load('convention')))->toBeNull();
    });

    it('reprend les fiches marquées « (MJ) » dans le nom, sans toucher celles d\'une autre convention', function (): void {
        $mj = conventionJustice();
        $other = app(SaveConvention::class)->handle(new ConventionInput('Entreprise Démo', 'ED', '#0f7c86', false));
        $a = conventionMember('Awa', 'Dossou (MJ)');
        $b = conventionMember('Koffi (mj)', 'Exemple', '+229 01 97 00 00 02');
        $c = conventionMember('Ama', 'Houngbo (MJ)', '+229 01 97 00 00 03');
        app(AssignConvention::class)->handle($c, $other);
        conventionMember('Sèna', 'MJ Démo', '+229 01 97 00 00 04');

        expect(app(AdoptNameSuffix::class)->candidates($mj)->pluck('id')->all())->toEqualCanonicalizing([$a->id, $b->id]);
        expect(app(AdoptNameSuffix::class)->handle($mj))->toBe(2);

        expect($a->refresh()->last_name)->toBe('Dossou')->and($a->convention_id)->toBe($mj->id)
            ->and($b->refresh()->first_name)->toBe('Koffi')->and($b->convention_id)->toBe($mj->id)
            ->and($c->refresh()->last_name)->toBe('Houngbo (MJ)')->and($c->convention_id)->toBe($other->id)
            ->and(AdoptNameSuffix::strip('(MJ)', 'MJ'))->toBe('(MJ)')
            ->and(AdoptNameSuffix::strip('Dossou ( mj ) ', 'MJ'))->toBe('Dossou');
    });
});

describe('étiquettes', function (): void {
    it('crée, renomme et refuse un doublon', function (): void {
        $student = app(SaveTag::class)->handle(' Étudiant ');
        expect($student->name->in())->toBe('Étudiant');

        expect(fn () => app(SaveTag::class)->handle('étudiant'))->toThrow(ClientRefused::class, __('clients::clients.errors.tag_exists'));
        expect(fn () => app(SaveTag::class)->handle(''))->toThrow(ClientRefused::class, __('clients::clients.errors.tag_name_required'));

        app(SaveTag::class)->handle('Étudiante', $student);
        expect($student->refresh()->name->in())->toBe('Étudiante')->and(Tag::query()->count())->toBe(1);
    });

    it('n\'ajoute que des étiquettes en usage, et laisse retirer une étiquette retirée de la liste', function (): void {
        $student = app(SaveTag::class)->handle('Étudiant');
        $coaching = app(SaveTag::class)->handle('Coaching perso');
        $awa = conventionMember();

        expect(app(SetClientTags::class)->handle($awa, [$coaching->id, $student->id], $this->reception->id))->toBe([$student->id, $coaching->id]);

        app(ArchiveTag::class)->handle($student);
        $old = app(SaveTag::class)->handle('Ancien');
        app(ArchiveTag::class)->handle($old);

        expect(app(SetClientTags::class)->handle($awa, [$student->id, $coaching->id, $old->id]))->toBe([$student->id, $coaching->id])
            ->and(app(SetClientTags::class)->handle($awa, [$coaching->id]))->toBe([$coaching->id])
            ->and(app(ClientGroups::class)->tags()->pluck('name')->map->in()->all())->toBe(['Coaching perso']);
    });
});

describe('écran des réglages', function (): void {
    it('est réservé à la direction : le gérant et l\'accueil ne l\'ont pas', function (): void {
        $this->actingAs($this->director)->get(route('settings.conventions'))->assertOk()->assertSee(__('clients::clients.groups.title'));
        $this->actingAs($this->manager)->get(route('settings.conventions'))->assertForbidden();
        $this->actingAs($this->reception)->get(route('settings.conventions'))->assertForbidden();
    });

    it('crée une convention depuis un modèle, l\'aperçu du badge suit, et ajoute des étiquettes', function (): void {
        Livewire::actingAs($this->director)->test(ClientGroupsSettings::class)
            ->call('startConvention', 'administration')
            ->assertSet('color', '#1d5fc4')
            ->assertSet('asksReference', true)
            ->set('name', 'Ministère de la Justice')->set('badge', 'MJ')
            ->call('saveConvention')
            ->assertHasNoErrors()
            ->assertSet('editing', null)
            ->assertSee('Ministère de la Justice')
            ->call('addTag', 'Étudiant')
            ->set('newTag', 'Coaching perso')->call('addTag')
            ->assertSet('newTag', '')
            ->call('addTag', 'étudiant')
            ->assertHasErrors('newTag');

        expect(Convention::query()->sole()->created_by)->toBe($this->director->id)
            ->and(Tag::query()->count())->toBe(2);
    });

    it('propose de reprendre les « (MJ) » des noms et les reprend d\'un geste', function (): void {
        $mj = conventionJustice();
        $awa = conventionMember('Awa', 'Dossou (MJ)');

        Livewire::actingAs($this->director)->test(ClientGroupsSettings::class)
            ->assertSee(trans_choice('clients::clients.groups.legacy', 1, ['count' => 1, 'badge' => 'MJ']))
            ->call('adopt', $mj->public_id)
            ->assertSet('notice', trans_choice('clients::clients.groups.adopted', 1, ['count' => 1, 'name' => 'Ministère de la Justice']));

        expect($awa->refresh()->last_name)->toBe('Dossou')->and($awa->convention_id)->toBe($mj->id);
    });
});

describe('fiche, inscription, liste et scan', function (): void {
    it('rattache depuis la fiche et pose les étiquettes d\'un toucher', function (): void {
        $mj = conventionJustice();
        $tag = app(SaveTag::class)->handle('Étudiant');
        $awa = conventionMember();

        Livewire::actingAs($this->reception)->test(ClientGroupsPanel::class, ['personId' => $awa->id])
            ->call('pickConvention', $mj->public_id)
            ->assertDispatched('client-groups-changed')
            ->set('reference', 'MJ-4521')->call('saveReference')
            ->call('toggleTag', $tag->id)
            ->assertSet('saved', 'tags');

        expect($awa->refresh()->convention_id)->toBe($mj->id)
            ->and($awa->convention_ref)->toBe('MJ-4521')
            ->and($awa->tags()->pluck('client_tags.id')->all())->toBe([$tag->id]);

        Livewire::actingAs($this->reception)->test(ClientGroupsPanel::class, ['personId' => $awa->id])
            ->call('toggleTag', $tag->id)
            ->call('pickConvention', null);
        expect($awa->refresh()->convention_id)->toBeNull()->and($awa->tags()->count())->toBe(0);
    });

    it('montre la convention au coach sans lui laisser la changer', function (): void {
        $mj = conventionJustice();
        $awa = conventionMember();
        app(AssignConvention::class)->handle($awa, $mj);

        Livewire::actingAs($this->coach)->test(ClientGroupsPanel::class, ['personId' => $awa->id])
            ->assertSee('Ministère de la Justice')
            ->call('pickConvention', null)
            ->assertForbidden();
        expect($awa->refresh()->convention_id)->toBe($mj->id);
    });

    it('rattache à l\'inscription, avec matricule et étiquettes', function (): void {
        $mj = conventionJustice();
        $tag = app(SaveTag::class)->handle('Étudiant');

        Livewire::actingAs($this->reception)->test(ClientRegister::class)
            ->assertSee('Ministère de la Justice')
            ->set('firstName', 'Awa')->set('lastName', 'Démo')->set('phone', '+229 01 97 00 00 01')
            ->set('conventionId', $mj->public_id)->set('conventionRef', 'MJ-77')
            ->call('toggleTag', $tag->id)
            ->call('create')
            ->assertHasNoErrors();

        $awa = Person::query()->sole();
        expect($awa->convention_id)->toBe($mj->id)
            ->and($awa->convention_ref)->toBe('MJ-77')
            ->and($awa->tags()->pluck('client_tags.id')->all())->toBe([$tag->id]);
    });

    it('affiche le badge dans la liste, sur la fiche et au scan, et le retire quand la convention est terminée', function (): void {
        $mj = conventionJustice();
        $awa = conventionMember();
        app(AssignConvention::class)->handle($awa, $mj);

        Livewire::actingAs($this->reception)->test(ClientList::class)->assertSee('MJ');
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $awa->public_id])->assertSee('Ministère de la Justice');

        $this->actingAs($this->reception);
        $card = app(ScanLookup::class)->lookup((string) $awa->refresh()->code);
        expect($card->partner)->toBe('Ministère de la Justice')
            ->and($card->partnerColor)->toBe('#1d5fc4')
            ->and(ClientDirectory::card($awa->load('convention'))->convention?->badge)->toBe('MJ');

        app(ArchiveConvention::class)->handle($mj);
        expect(ClientDirectory::card($awa->refresh()->load('convention'))->convention)->toBeNull();
    });
});
