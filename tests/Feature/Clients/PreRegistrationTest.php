<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\ChangePreRegistrationPhoto;
use App\Modules\Clients\Actions\ClaimPreRegistration;
use App\Modules\Clients\Actions\PreRegisterClient;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SwitchPreRegistration;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\PreRegistrationInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientRegister;
use App\Modules\Clients\Livewire\PreRegister;
use App\Modules\Clients\Livewire\PreRegistrationSettings;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\PreRegistration;
use App\Modules\Clients\Queries\ClientConsents;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Contracts\Settings;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Shell\Enums\ScanResult;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Branches\BranchContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 2]);
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FID', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Exemple', 'accueil@example.test', Role::Reception, $this->branch->id));
});

function preJpeg(int $width = 900, int $height = 700): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 150, 120, 100));
    ob_start();
    imagejpeg($image);

    return (string) ob_get_clean();
}

function preRegister(string $phone = '01 97 00 00 01', ?int $branchId = null, bool $offers = false): PreRegistration
{
    return app(PreRegisterClient::class)->handle(new PreRegistrationInput(
        $branchId ?? test()->branch->id, 'awa', 'dossou', $phone, CarbonImmutable::parse('1998-04-12'), $offers,
    ));
}

describe('pré-inscription sur le téléphone', function (): void {
    it('enregistre la personne pour 7 jours avec un code court, sans doublon pour le même numéro', function (): void {
        $pre = preRegister();

        expect($pre->code)->toMatch('/^['.PreRegistration::ALPHABET.']{6}$/')
            ->and($pre->first_name)->toBe('Awa')
            ->and($pre->last_name)->toBe('Dossou')
            ->and($pre->phone)->toBe('+2290197000001')
            ->and($pre->branch_id)->toBe($this->branch->id)
            ->and($pre->expires_at->diffInDays(CarbonImmutable::now()->addDays(7)))->toBeLessThan(1.0);

        $again = preRegister('+229 01 97 00 00 01', offers: true);
        expect($again->id)->toBe($pre->id)
            ->and($again->code)->toBe($pre->code)
            ->and($again->whatsapp_offers)->toBeTrue()
            ->and(PreRegistration::query()->count())->toBe(1);

        // Même numéro dans un autre club : une autre pré-inscription.
        expect(preRegister(branchId: $this->other->id)->id)->not->toBe($pre->id);
    });

    it('refuse un club fermé, inconnu, ou un numéro manquant', function (): void {
        app(SwitchPreRegistration::class)->handle($this->branch->id, false);

        expect(fn () => preRegister())->toThrow(ClientRefused::class, 'La pré-inscription n\'est pas ouverte dans ce club.')
            ->and(fn () => preRegister(branchId: 9999))->toThrow(ClientRefused::class)
            ->and(fn () => preRegister('  ', $this->other->id))->toThrow(ClientRefused::class, 'Le numéro de téléphone est obligatoire.');
    });

    it('lit le code de l\'affiche, avec ou sans tiret, en majuscules ou non', function (): void {
        expect(PreRegistration::codeFrom('PRE-7K4QMX'))->toBe('7K4QMX')
            ->and(PreRegistration::codeFrom(' pre 7k4qmx '))->toBe('7K4QMX')
            ->and(PreRegistration::codeFrom('PRE-7K4QM0'))->toBeNull()
            ->and(PreRegistration::codeFrom('LG000123'))->toBeNull();
    });

    it('pose un selfie carré réencodé, remplace l\'ancien, et refuse une pré-inscription expirée', function (): void {
        $pre = preRegister();
        $photos = app(ChangePreRegistrationPhoto::class);

        $photos->handle($pre, preJpeg());
        $first = (string) $pre->photo_path;
        expect(getimagesizefromstring((string) Storage::disk('local')->get($first)))->toMatchArray([0 => 400, 1 => 400]);

        $photos->handle($pre, preJpeg(700, 900));
        Storage::disk('local')->assertMissing($first);
        Storage::disk('local')->assertExists((string) $pre->photo_path);

        $this->travel(8)->days();
        expect(fn () => $photos->handle($pre, preJpeg()))->toThrow(ClientRefused::class);
    });

    it('efface les pré-inscriptions expirées et leur selfie, chaque heure ou à la suivante', function (): void {
        $old = preRegister();
        app(ChangePreRegistrationPhoto::class)->handle($old, preJpeg());
        $path = (string) $old->photo_path;

        $this->travel(7)->days();
        $this->travel(1)->minutes();
        $kept = preRegister('01 60 00 00 02', $this->other->id); // la nouvelle purge l'ancienne

        expect(PreRegistration::query()->withoutGlobalScopes()->pluck('id')->all())->toBe([$kept->id]);
        Storage::disk('local')->assertMissing($path);

        $this->travel(8)->days();
        $this->artisan('clients:purge-pre-registrations')->expectsOutput('1')->assertSuccessful();
        expect(PreRegistration::query()->withoutGlobalScopes()->count())->toBe(0);
    });
});

describe('reprise à l\'accueil', function (): void {
    it('passe le selfie et l\'accord WhatsApp sur la fiche, puis efface la pré-inscription', function (): void {
        $pre = preRegister(offers: true);
        app(ChangePreRegistrationPhoto::class)->handle($pre, preJpeg());
        $selfie = (string) $pre->photo_path;
        $person = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+2290197000001'));

        app(ClaimPreRegistration::class)->handle($pre, $person);

        expect($person->fresh()?->photo_path)->not->toBeNull()
            ->and(app(ClientConsents::class)->current($person->id)['offers_whatsapp'])->toMatchArray(['granted' => true, 'source' => 'pre_registration'])
            ->and(app(ClientConsents::class)->current($person->id)['offers_whatsapp']['at']?->equalTo($pre->created_at))->toBeTrue()
            ->and(PreRegistration::query()->withoutGlobalScopes()->count())->toBe(0);
        Storage::disk('local')->assertMissing($selfie);
    });

    it('garde la photo prise au poste, ou aucune si l\'accueil a écarté le selfie', function (): void {
        $register = app(RegisterClient::class);
        $withPhoto = $register->handle(new ClientInput('Awa', 'Dossou', '+2290197000001'));
        app(ChangeClientPhoto::class)->handle($withPhoto, preJpeg());
        $own = $withPhoto->fresh()?->photo_path;

        $pre = preRegister();
        app(ChangePreRegistrationPhoto::class)->handle($pre, preJpeg());
        app(ClaimPreRegistration::class)->handle($pre, $withPhoto->fresh() ?? $withPhoto);
        expect($withPhoto->fresh()?->photo_path)->toBe($own);

        $refused = $register->handle(new ClientInput('Koffi', 'Exemple', '+2290160000002'));
        $second = preRegister('01 60 00 00 02');
        app(ChangePreRegistrationPhoto::class)->handle($second, preJpeg());
        app(ClaimPreRegistration::class)->handle($second, $refused, takePhoto: false);
        expect($refused->fresh()?->photo_path)->toBeNull()
            ->and(app(ClientConsents::class)->current($refused->id)['offers_whatsapp'])->toMatchArray(['granted' => false, 'recorded' => false]);
    });

    it('reprend un code scanné à l\'accueil et crée la fiche avec le selfie', function (): void {
        $pre = preRegister(offers: true);
        app(ChangePreRegistrationPhoto::class)->handle($pre, preJpeg());
        app(BranchContext::class)->set($this->branch->id);

        $component = Livewire::actingAs($this->reception)->withQueryParams(['pre' => 'PRE-'.$pre->code])->test(ClientRegister::class)
            ->assertSet('firstName', 'Awa')->assertSet('lastName', 'Dossou')->assertSet('phone', '0197000001')
            ->assertSet('birthDate', '1998-04-12')->assertSet('usePrePhoto', true)
            ->assertSee('Pré-inscription de Awa Dossou')
            ->assertSee('Selfie envoyé par le client')
            ->call('create')
            ->assertHasNoErrors();

        $person = Person::query()->firstOrFail();
        $component->assertRedirect(route('clients.show', $person->public_id));
        expect($person->photo_path)->not->toBeNull()
            ->and(app(ClientConsents::class)->current($person->id)['offers_whatsapp']['granted'])->toBeTrue()
            ->and($person->birth_date?->toDateString())->toBe('1998-04-12')
            ->and(PreRegistration::query()->count())->toBe(0);
    });

    it('propose les pré-inscriptions en attente et celle du numéro tapé, sans reprendre un selfie écarté', function (): void {
        $pre = preRegister();
        app(ChangePreRegistrationPhoto::class)->handle($pre, preJpeg());
        preRegister('01 60 00 00 02', $this->other->id); // autre club : invisible ici
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->reception)->test(ClientRegister::class)
            ->assertSee('1 pré-inscription attend l\'accueil')
            ->assertSee('Awa Dossou')
            ->set('phone', '97 00 00 01')
            ->assertSee('Pré-inscription trouvée : Awa Dossou')
            ->call('resume', $pre->code)
            ->assertSet('firstName', 'Awa')
            ->assertDispatched('ng-photo-preset')
            ->assertDontSee('Pré-inscription trouvée')
            ->call('forgetPhoto')
            ->assertSet('usePrePhoto', false)
            ->call('create')
            ->assertHasNoErrors();

        expect(Person::query()->firstOrFail()->photo_path)->toBeNull()
            ->and(PreRegistration::query()->count())->toBe(0);
    });

    it('dit quand une pré-inscription n\'existe plus, et laisse annuler la reprise', function (): void {
        $pre = preRegister();
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->reception)->test(ClientRegister::class)
            ->call('resume', 'PRE-ZZZZZZ')
            ->assertHasErrors('pre')
            ->call('resume', $pre->code)
            ->assertSet('preCode', $pre->code)
            ->call('forgetPre')
            ->assertSet('preCode', null)
            ->assertSet('firstName', '');
        expect(PreRegistration::query()->count())->toBe(1);
    });

    it('montre la pré-inscription au scan, avec « Reprendre » pour l\'accueil seulement', function (): void {
        $pre = preRegister();
        $coach = app(InviteStaff::class)->handle(new NewStaff('Koffi Démo', 'coach@example.test', Role::Coach, $this->branch->id));
        app(BranchContext::class)->set($this->branch->id);

        $this->actingAs($this->reception);
        $card = app(ScanLookup::class)->lookup('pre-'.mb_strtolower($pre->code));
        expect($card->result)->toBe(ScanResult::Pending)
            ->and($card->headline)->toBe('Pré-inscription en ligne')
            ->and($card->name)->toBe('Awa Dossou')
            ->and($card->actions)->toHaveCount(1)
            ->and($card->actions[0]->url)->toBe(route('clients.create', ['pre' => $pre->code]));

        $this->actingAs($coach);
        expect(app(ScanLookup::class)->lookup('PRE-'.$pre->code)->actions)->toBe([]);

        // Le selfie est servi à l'équipe de la succursale, jamais à une autre.
        app(ChangePreRegistrationPhoto::class)->handle($pre, preJpeg());
        $this->actingAs($this->reception)->get(route('clients.pre.photo', $pre->public_id))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('clients.pre.photo', 'inconnu'))->assertNotFound();
    });
});

describe('page publique', function (): void {
    it('s\'ouvre par le code du club et mène au selfie puis au code à montrer', function (): void {
        Livewire::withQueryParams([])->test(PreRegister::class, ['club' => 'cal'])
            ->assertSee('Inscris-toi en une minute')
            ->assertSee('Club Démo Calavi')
            ->set('firstName', 'Awa')->set('lastName', 'Dossou')->set('phone', '01 97 00 00 01')->set('whatsappOffers', true)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('step', 'photo')
            ->assertSee('Ajoute ta photo')
            ->set('photo', UploadedFile::fake()->image('selfie.jpg', 900, 900))
            ->call('savePhoto')
            ->assertHasNoErrors()
            ->assertSet('step', 'done')
            ->assertSee('C\'est noté, Awa')
            ->assertSee('PRE-'.PreRegistration::query()->withoutGlobalScopes()->value('code'));

        $pre = PreRegistration::query()->withoutGlobalScopes()->firstOrFail();
        expect($pre->photo_path)->not->toBeNull()->and($pre->whatsapp_offers)->toBeTrue();
    });

    it('se ferme avec le réglage, et répond introuvable pour un club inconnu', function (): void {
        $this->get('/inscription/cal')->assertOk()->assertSee('Inscris-toi en une minute');
        $this->get('/inscription/zzz')->assertNotFound();

        app(SwitchPreRegistration::class)->handle($this->branch->id, false);
        $this->get('/inscription/cal')->assertNotFound();
        $this->get('/inscription/fid')->assertOk();
    });

    it('ignore les robots et freine les essais répétés', function (): void {
        Livewire::test(PreRegister::class, ['club' => 'CAL'])
            ->set('firstName', 'Robot')->set('lastName', 'Spam')->set('phone', '01 00 00 00 00')->set('website', 'https://spam.example.test')
            ->call('submit')
            ->assertStatus(422);
        expect(PreRegistration::query()->withoutGlobalScopes()->count())->toBe(0);

        RateLimiter::clear('clients.pre:127.0.0.1');
        $page = Livewire::test(PreRegister::class, ['club' => 'CAL'])->set('firstName', 'Awa')->set('lastName', 'Dossou');
        foreach (range(1, 5) as $i) {
            $page->set('phone', '01 97 00 00 0'.$i)->call('submit')->assertHasNoErrors()->call('restart')
                ->set('firstName', 'Awa')->set('lastName', 'Dossou');
        }
        $page->set('phone', '01 97 00 00 09')->call('submit')
            ->assertHasErrors('phone')
            ->assertSee('Trop d\'essais depuis ce téléphone');
    });
});

describe('réglages et affiche', function (): void {
    it('laisse la direction ouvrir ou fermer la page, avec son lien et son affiche', function (): void {
        $manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
        app(BranchContext::class)->set($this->branch->id);
        preRegister();

        Livewire::actingAs($manager)->test(PreRegistrationSettings::class)
            ->assertSee('Pré-inscription par QR code')
            ->assertSee('Club Démo Calavi')
            ->assertDontSee('Club Démo Fidjrossè')
            ->assertSee(route('clients.pre.form', ['club' => 'cal']))
            ->assertSee('1 pré-inscription attend l\'accueil')
            ->call('toggle', $this->branch->id)
            ->assertSee('Pré-inscription fermée à Club Démo Calavi.')
            ->call('toggle', $this->other->id)
            ->assertNotFound();
        expect(app(Settings::class)->get('clients.pre_registration', $this->branch->id))->toBeFalse()
            ->and(app(Settings::class)->get('clients.pre_registration', $this->other->id))->toBeTrue();

        $this->actingAs($manager)->get(route('settings.pre-registration.poster', ['club' => 'cal']))
            ->assertOk()
            ->assertSee('Pas de file à l\'accueil')
            ->assertSee('Club Démo Calavi')
            ->assertSee(preg_replace('#^https?://#', '', route('clients.pre.form', ['club' => 'cal'])));
        $this->actingAs($manager)->get(route('settings.pre-registration.poster', ['club' => 'fid']))->assertNotFound();
    });

    it('reste fermée à l\'accueil', function (): void {
        app(BranchContext::class)->set($this->branch->id);

        Livewire::actingAs($this->reception)->test(PreRegistrationSettings::class)->assertForbidden();
        $this->actingAs($this->reception)->get(route('settings.pre-registration.poster', ['club' => 'cal']))->assertForbidden();
    });
});
