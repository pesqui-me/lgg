<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Actions\SetOfferPrice;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\ArchiveClient;
use App\Modules\Clients\Actions\ArchiveTag;
use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\PreRegisterClient;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Actions\SaveTag;
use App\Modules\Clients\Actions\SetClientTags;
use App\Modules\Clients\Actions\TagClients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Data\PreRegistrationInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Models\Person;
use App\Modules\Entitlements\Actions\GrantEntitlement;
use App\Modules\Entitlements\Data\GrantInput;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 1]);
    // Jeudi 10 décembre 2026 à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    $this->monthly = app(CreateOffer::class)->handle(new OfferInput('MENSUEL', ['fr' => 'Mensuel musculation'], OfferKind::Membership, 1, DurationUnit::Month));
    app(SetOfferPrice::class)->handle($this->monthly, $this->branch->id, '15000');
    app(BranchContext::class)->set($this->branch->id);

    // Awa finit dans 3 jours, Bio est actif, Ema a fini il y a 16 jours, Noé n'a jamais rien pris.
    $this->awa = listClient('Awa', 'Dossou', 1, '2026-11-14');
    $this->bio = listClient('Bio', 'Mensah', 2, '2026-12-01');
    $this->ema = listClient('Ema', 'Zinsou', 3, '2026-10-25');
    $this->noe = listClient('Noé', 'Agossou', 4);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function listClient(string $first, string $last, int $n, ?string $start = null): Person
{
    $person = app(RegisterClient::class)->handle(new ClientInput($first, $last, '+229 01 97 00 00 0'.$n));
    if ($start !== null) {
        app(GrantEntitlement::class)->handle(new GrantInput($person->id, test()->monthly->public_id, test()->branch->id, CarbonImmutable::parse($start)));
    }

    return $person;
}

describe('filtres', function (): void {
    it('compte chaque filtre et n\'affiche que les clients concernés', function (): void {
        $list = Livewire::actingAs($this->reception)->test(ClientList::class)
            ->assertSee('4 fiches · communes à toutes les succursales')
            ->assertSee(['Tous', 'Actifs', 'Expirent sous 7 jours', 'À relancer', 'Sans photo'])
            ->assertDontSee('En pause');

        $list->call('pick', 'ending')
            ->assertSet('filter', 'ending')
            ->assertSee('Awa Dossou')->assertSee('Expire dans 3 j')->assertSee('Mensuel musculation')
            ->assertDontSee('Bio Mensah')->assertDontSee('Ema Zinsou');

        $list->call('pick', 'active')->assertSee('Awa Dossou')->assertSee('Bio Mensah')->assertSee('Actif · 21 j')->assertDontSee('Noé Agossou');

        $list->call('pick', 'lapsed')->assertSee('Ema Zinsou')->assertSee('Expiré depuis 16 j')->assertDontSee('Awa Dossou');

        $list->call('pick', 'all')->assertSee('Noé Agossou')->assertSee('Sans formule');
    });

    it('propose de renouveler à qui finit ou vient de finir, et de relancer sur WhatsApp', function (): void {
        Livewire::actingAs($this->reception)->test(ClientList::class)
            ->call('pick', 'ending')
            ->assertSeeHtml(e(route('sales.create', ['client' => $this->awa->code, 'offre' => 'MENSUEL'])))
            ->call('pick', 'lapsed')
            ->assertSeeHtml(e(route('sales.create', ['client' => $this->ema->code, 'offre' => 'MENSUEL'])))
            ->assertSeeHtml('https://wa.me/2290197000003?text='.rawurlencode('Bonjour Ema, votre abonnement « Mensuel musculation » s\'est terminé le 24 novembre.'));
    });

    it('cherche dans le filtre choisi', function (): void {
        Livewire::actingAs($this->reception)->test(ClientList::class)
            ->call('pick', 'active')
            ->set('search', 'bio')
            ->assertSee('Bio Mensah')->assertDontSee('Awa Dossou')
            ->set('search', '01 97 00 00 01')
            ->assertSee('Awa Dossou')->assertDontSee('Bio Mensah')
            ->set('search', 'ema')
            ->assertSee('Personne ne correspond');
    });

    it('filtre par convention et par étiquette', function (): void {
        $mj = app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', 'MJ', '#1d5fc4', false));
        app(AssignConvention::class)->handle($this->bio, $mj);
        $student = app(SaveTag::class)->handle('Étudiant');
        app(SetClientTags::class)->handle($this->noe, [$student->id]);

        Livewire::actingAs($this->reception)->test(ClientList::class)
            ->assertSee('Ministère de la Justice')->assertSee('Étudiant')
            ->call('pick', 'convention-'.$mj->public_id)
            ->assertSee('Bio Mensah')->assertDontSee('Awa Dossou')
            ->call('pick', 'tag-'.$student->public_id)
            ->assertSee('Noé Agossou')->assertDontSee('Bio Mensah');
    });

    it('montre les pré-inscriptions à finir, en tête de liste et dans leur filtre', function (): void {
        $pre = app(PreRegisterClient::class)->handle(new PreRegistrationInput($this->branch->id, 'Joëlle', 'Exemple', '01 67 22 33 44', null, false));

        Livewire::actingAs($this->reception)->test(ClientList::class)
            ->assertSee('1 pré-inscription attend l\'accueil')
            ->assertSee('Joëlle Exemple')
            ->assertSeeHtml(e(route('clients.create', ['pre' => $pre->code])))
            ->call('pick', 'pre')
            ->assertSee('Finir l\'inscription')->assertDontSee('Awa Dossou');
    });

    it('revient à « Tous » pour un filtre inconnu, et montre les fiches archivées à part', function (): void {
        app(ArchiveClient::class)->handle($this->noe);

        Livewire::actingAs($this->reception)->withQueryParams(['filtre' => 'nimporte'])->test(ClientList::class)
            ->assertSet('filter', 'all')
            ->assertDontSee('Noé Agossou')
            ->call('pick', 'archived')
            ->assertSee('Noé Agossou')->assertSee('Archivée')
            ->assertDontSee('Choisir toute la page');
    });
});

describe('sélection', function (): void {
    it('pose et retire une étiquette sur plusieurs fiches', function (): void {
        $student = app(SaveTag::class)->handle('Étudiant');

        Livewire::actingAs($this->reception)->test(ClientList::class)
            ->assertSee('Choisir toute la page')
            ->set('selected', [$this->awa->public_id, $this->bio->public_id])
            ->call('tagSelected', $student->public_id, true)
            ->assertSet('notice', '« Étudiant » posée sur 2 fiches.')
            ->assertSet('selected', [])
            ->set('selected', [$this->awa->public_id])
            ->call('tagSelected', $student->public_id, false)
            ->assertSet('notice', '« Étudiant » retirée de 1 fiche.');

        expect($student->people()->pluck('people.id')->all())->toBe([$this->bio->id]);
    });

    it('prépare un message WhatsApp par client, prénom compris', function (): void {
        Livewire::actingAs($this->reception)->test(ClientList::class)
            ->set('selected', [$this->awa->public_id, $this->ema->public_id])
            ->call('compose')
            ->assertSet('message', 'Bonjour {prénom}, ')
            ->set('message', 'Bonjour {prénom}, la salle ferme à 18 h demain.')
            ->assertSee('Message WhatsApp')
            ->assertSeeHtml('https://wa.me/2290197000001?text='.rawurlencode('Bonjour Awa, la salle ferme à 18 h demain.'))
            ->assertSeeHtml('https://wa.me/2290197000003?text='.rawurlencode('Bonjour Ema, la salle ferme à 18 h demain.'))
            ->call('closeMessage')
            ->assertSet('message', null);
    });

    it('laisse le coach regarder sans cocher ni agir', function (): void {
        $student = app(SaveTag::class)->handle('Étudiant');

        Livewire::actingAs($this->coach)->test(ClientList::class)
            ->assertSee('Awa Dossou')
            ->assertDontSee('Choisir toute la page')
            ->assertDontSee('Renouveler')
            ->set('selected', [$this->awa->public_id])
            ->call('tagSelected', $student->public_id, true)
            ->assertForbidden();
    });
});

describe('étiquette sur plusieurs fiches', function (): void {
    it('ne compte que les fiches changées, et refuse une étiquette retirée ou une sélection démesurée', function (): void {
        $student = app(SaveTag::class)->handle('Étudiant');
        $tags = app(TagClients::class);

        expect($tags->handle([$this->awa->id, $this->bio->id], $student, true, $this->reception->id))->toBe(2)
            ->and($tags->handle([$this->awa->id, $this->bio->id, $this->ema->id], $student))->toBe(1)
            ->and($tags->handle([$this->awa->id, $this->noe->id], $student, false))->toBe(1);

        app(ArchiveTag::class)->handle($student);
        expect(fn () => $tags->handle([$this->noe->id], $student->refresh()))->toThrow(ClientRefused::class, __('clients::clients.errors.tag_archived'))
            ->and($tags->handle([$this->bio->id], $student, false))->toBe(1)
            ->and(fn () => $tags->handle(range(1, TagClients::MAX + 1), app(SaveTag::class)->handle('Matin')))->toThrow(ClientRefused::class, __('clients::clients.errors.too_many_selected'));
    });
});
