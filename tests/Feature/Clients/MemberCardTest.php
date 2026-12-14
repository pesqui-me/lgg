<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\ArchiveClient;
use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RecordCardDelivery;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Enums\CardMethod;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientCardPanel;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Livewire\ClientList;
use App\Modules\Clients\Livewire\MemberCardsPage;
use App\Modules\Clients\Models\CardDelivery;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Clients\Queries\MemberCards;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Shell\Queries\ScanLookup;
use App\Support\Branches\BranchContext;
use App\Support\Ui\Code128;
use App\Support\Ui\Ink;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 2]);
    // Jeudi 10 décembre 2026, 11 h à Porto-Novo.
    CarbonImmutable::setTestNow('2026-12-10 10:00:00');
    app(UpdateSetting::class)->handle('clients.phone_prefix', '+229', SettingScope::Organization);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->other = app(CreateBranch::class)->handle(new NewBranch('FDS', 'Club Démo Fidjrossè', 'Africa/Porto-Novo'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01'), $this->reception->id);
    $this->koffi = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Mensah', '+229 01 97 00 00 02'), $this->reception->id);
    $this->mariam = app(RegisterClient::class)->handle(new ClientInput('Mariam', 'Salami', '+229 01 97 00 00 03'), $this->reception->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Un portrait dessiné (aucune vraie personne). */
function cardJpeg(): string
{
    $image = imagecreatetruecolor(600, 600);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 233, 217, 196));
    imagefilledellipse($image, 300, 260, 220, 260, (int) imagecolorallocate($image, 138, 90, 60));
    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

/** @param  list<Person>  $people */
function cardPrint(array $people, CardMethod $method, ?int $branchId, int $start = 1): void
{
    app(RecordCardDelivery::class)->handle($people, $method, $branchId, null, $start);
}

describe('code-barres et couleurs', function (): void {
    it('code en Code 128 : jeu B pour les lettres, jeu C pour les suites de chiffres', function (): void {
        $code = Code128::of('LG000032');
        expect($code->symbols)->toBe([104, 44, 39, 99, 0, 0, 32, 97, 106])
            ->and($code->modules())->toBe(101)
            ->and($code->width())->toBe(121);

        // Ancien code de 13 chiffres (cartes nogymv2) : jeu C, puis le dernier chiffre en jeu B.
        expect(Code128::of('2004513687214')->symbols)->toBe([105, 20, 4, 51, 36, 87, 21, 100, 20, 100, 106]);

        $bars = $code->bars();
        expect($bars[0])->toBe([0, 2])
            ->and(array_sum(array_column($bars, 1)))->toBeLessThan($code->modules())
            ->and($code->path())->toStartWith('M10 0h2v1h-2z');

        expect(fn () => Code128::of('Café'))->toThrow(InvalidArgumentException::class);
    });

    it('écrit en noir ou en blanc selon le fond', function (): void {
        expect(Ink::on('#f39000'))->toBe(Ink::DARK)
            ->and(Ink::on('#1D5FC4'))->toBe(Ink::LIGHT)
            ->and(Ink::on('pas une couleur'))->toBe(Ink::DARK);
    });
});

describe('lien et remises', function (): void {
    it('donne un jeton de carte stable, en minuscules', function (): void {
        $token = app(IssueCardToken::class)->handle($this->awa);

        expect($token)->toMatch('/^[a-z2-9]{26}$/')
            ->and(app(IssueCardToken::class)->handle($this->awa->fresh()))->toBe($token)
            ->and($this->awa->fresh()->card_token)->toBe($token)
            ->and(app(IssueCardToken::class)->handle($this->koffi))->not->toBe($token);
    });

    it('note chaque carte, à l\'emplacement suivant de la planche', function (): void {
        $deliveries = app(RecordCardDelivery::class)->handle([$this->awa, $this->koffi, $this->mariam], CardMethod::Sheet, $this->branch->id, $this->reception->id, 9);

        expect(array_map(fn (CardDelivery $d): ?int => $d->slot, $deliveries))->toBe([9, 10, 1])
            ->and($this->awa->fresh()->card_token)->not->toBeNull()
            ->and($deliveries[0]->created_by)->toBe($this->reception->id);

        $pvc = app(RecordCardDelivery::class)->handle([$this->awa], CardMethod::Card, $this->branch->id);
        expect($pvc[0]->slot)->toBeNull();

        expect(fn () => app(RecordCardDelivery::class)->handle([$this->awa], CardMethod::Sheet, null, null, 11))->toThrow(ClientRefused::class);
        app(ArchiveClient::class)->handle($this->koffi);
        expect(fn () => app(RecordCardDelivery::class)->handle([$this->koffi->fresh()], CardMethod::Card))->toThrow(ClientRefused::class);
    });

    it('propose le format et l\'emplacement de la dernière impression de la succursale', function (): void {
        $cards = app(MemberCards::class);
        expect($cards->defaults($this->branch->id))->toBe(['format' => CardMethod::Sheet, 'remembered' => false, 'slot' => 1, 'after' => null]);

        cardPrint([$this->awa, $this->koffi, $this->mariam], CardMethod::Sheet, $this->branch->id);
        expect($cards->defaults($this->branch->id))->toBe(['format' => CardMethod::Sheet, 'remembered' => true, 'slot' => 4, 'after' => 3]);

        // Un envoi WhatsApp ne change rien ; une planche finie repart d'une feuille neuve.
        cardPrint([$this->awa], CardMethod::WhatsApp, $this->branch->id);
        expect($cards->defaults($this->branch->id)['slot'])->toBe(4);
        cardPrint([$this->awa], CardMethod::Sheet, $this->branch->id, 10);
        expect($cards->defaults($this->branch->id))->toMatchArray(['slot' => 1, 'after' => null]);

        // L'imprimante à cartes d'une autre succursale ne change pas celle-ci.
        cardPrint([$this->awa], CardMethod::Card, $this->other->id);
        expect($cards->defaults($this->branch->id)['format'])->toBe(CardMethod::Sheet)
            ->and($cards->defaults($this->other->id)['format'])->toBe(CardMethod::Card);
    });

    it('prend les couleurs de la convention et prépare le message WhatsApp', function (): void {
        $mj = app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', 'MJ', '#1D5FC4'));
        app(AssignConvention::class)->handle($this->awa, $mj);
        app(IssueCardToken::class)->handle($this->awa);

        [$awa, $koffi] = app(MemberCards::class)->for([$this->awa->fresh(), $this->koffi->fresh()]);

        expect($awa->band)->toBe('#1d5fc4')
            ->and($awa->bandInk)->toBe(Ink::LIGHT)
            ->and($awa->stripe)->toBe(Ink::DARK)
            ->and($awa->convention)->toBe('Ministère de la Justice')
            ->and($awa->since)->toBe('décembre 2026')
            ->and($awa->phoneUrl)->toBe(route('clients.card.phone', $this->awa->fresh()->card_token))
            ->and($awa->whatsapp)->toStartWith('https://wa.me/2290197000001?text=Bonjour%20Awa')
            ->and($awa->whatsapp)->toContain(rawurlencode((string) $awa->phoneUrl));

        // Sans jeton, pas de lien à envoyer ; le modèle du club prend la couleur de la marque.
        expect($koffi->phoneUrl)->toBeNull()
            ->and($koffi->whatsapp)->toBeNull()
            ->and($koffi->convention)->toBeNull()
            ->and($koffi->stripe)->toBe($koffi->bandInk);
    });

    it('garde la sélection propre : identifiants valides, 50 au plus', function (): void {
        $ids = array_map(fn (int $i): string => str_pad((string) $i, 26, '0', STR_PAD_LEFT), range(1, 52));

        [$kept, $truncated] = MemberCards::ids(implode(',', [...$ids, 'pas-un-id', $ids[0]]));
        expect($kept)->toHaveCount(MemberCards::MAX)->and($truncated)->toBeTrue();
        expect(MemberCards::ids(' ,'.$this->awa->public_id.',,'))->toBe([[$this->awa->public_id], false]);
    });
});

describe('page des cartes', function (): void {
    it('prépare les cartes choisies pour l\'accueil, pas pour le coach', function (): void {
        $ids = $this->awa->public_id.','.$this->koffi->public_id;

        $this->actingAs($this->reception)->get(route('clients.cards', ['c' => $ids]))
            ->assertOk()
            ->assertSeeInOrder(['Cartes de membre', '2 clients choisis : Awa Dossou, Koffi Mensah', 'Planche A4, 10 cartes', 'Imprimer 2 cartes', 'Envoyer sur WhatsApp']);
        expect($this->awa->fresh()->card_token)->not->toBeNull()
            ->and($this->koffi->fresh()->card_token)->not->toBeNull();

        $this->actingAs($this->coach)->get(route('clients.cards', ['c' => $ids]))->assertForbidden();
        $this->actingAs($this->reception)->get(route('clients.cards'))->assertOk()->assertSee('Aucun client choisi');
    });

    it('note l\'impression puis ouvre la page à imprimer', function (): void {
        $ids = $this->awa->public_id.','.$this->koffi->public_id;
        Livewire::actingAs($this->reception)->withQueryParams(['c' => $ids])->test(MemberCardsPage::class)
            ->call('print', 'sheet', true, 4, false)
            ->assertRedirect(route('clients.cards.print', ['c' => $ids, 'format' => 'sheet', 'photo' => 1, 'start' => 4, 'back' => 0]));

        expect(CardDelivery::query()->orderBy('id')->get()->map(fn (CardDelivery $d): array => [$d->person_id, $d->method, $d->slot, $d->branch_id])->all())
            ->toBe([[$this->awa->id, CardMethod::Sheet, 4, $this->branch->id], [$this->koffi->id, CardMethod::Sheet, 5, $this->branch->id]]);

        Livewire::actingAs($this->reception)->withQueryParams(['c' => $ids])->test(MemberCardsPage::class)
            ->call('print', 'whatsapp', true, 1, false)->assertStatus(422);
        Livewire::actingAs($this->reception)->withQueryParams(['c' => $ids])->test(MemberCardsPage::class)
            ->call('sent', $this->koffi->public_id);
        expect(CardDelivery::query()->latest('id')->first()?->method)->toBe(CardMethod::WhatsApp);
    });
});

describe('impression', function (): void {
    it('imprime une carte par page à l\'imprimante à cartes, verso compris', function (): void {
        app(ChangeClientPhoto::class)->handle($this->awa, cardJpeg());
        cardPrint([$this->awa, $this->koffi], CardMethod::Card, $this->branch->id);
        $token = (string) $this->awa->fresh()->card_token;

        $page = $this->actingAs($this->reception)
            ->get(route('clients.cards.print', ['c' => $this->awa->public_id.','.$this->koffi->public_id, 'format' => 'card', 'photo' => 1, 'back' => 1]))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('size: 85.6mm 54mm', false)
            ->assertSeeInOrder(['Awa Dossou', (string) $this->awa->code, 'Membre depuis décembre 2026', 'Carte personnelle', 'Koffi Mensah'])
            ->assertSee('data-ng-qr="'.route('clients.card.phone', $token).'"', false)
            ->assertSee(Code128::of((string) $this->awa->code)->path(), false)
            ->getContent();

        expect(substr_count((string) $page, 'class="ng-print-page '))->toBe(4)
            ->and(substr_count((string) $page, '/photo?v='))->toBe(1);

        $this->actingAs($this->reception)
            ->get(route('clients.cards.print', ['c' => $this->awa->public_id, 'format' => 'card', 'photo' => 0, 'back' => 0]))
            ->assertDontSee('/photo?v=', false);
    });

    it('place les cartes sur la planche à partir de l\'emplacement choisi, versos inversés', function (): void {
        $ids = implode(',', [$this->awa->public_id, $this->koffi->public_id, $this->mariam->public_id]);

        $page = (string) $this->actingAs($this->reception)
            ->get(route('clients.cards.print', ['c' => $ids, 'format' => 'sheet', 'start' => 9, 'back' => 1]))
            ->assertOk()
            ->assertSee('size: A4', false)
            ->getContent();

        // Planche 1 : emplacements 9 et 10 (en bas) ; planche 2 : emplacement 1. Chaque recto a son verso.
        expect(substr_count($page, 'class="ng-print-page '))->toBe(4)
            ->and($page)->toContain('left: 17.4mm; top: 235.5mm')
            ->and($page)->toContain('left: 107mm; top: 235.5mm')
            ->and($page)->toContain('left: 17.4mm; top: 7.5mm');
        $fronts = strpos($page, 'Versos de la planche 1');
        expect(substr_count(substr($page, (int) $fronts, (int) strpos($page, 'Planche 2 sur 2') - (int) $fronts), 'left: 107mm; top: 235.5mm'))->toBe(1);
    });

    it('reste réservée à qui gère les clients', function (): void {
        $url = route('clients.cards.print', ['c' => $this->awa->public_id, 'format' => 'card']);
        $this->get($url)->assertRedirect();
        $this->actingAs($this->coach)->get($url)->assertForbidden();
        $this->actingAs($this->reception)->get(route('clients.cards.print', ['c' => $this->awa->public_id, 'format' => 'whatsapp']))->assertNotFound();
    });
});

describe('carte sur téléphone', function (): void {
    it('s\'ouvre sans compte, sans la photo', function (): void {
        app(ChangeClientPhoto::class)->handle($this->awa, cardJpeg());
        $token = app(IssueCardToken::class)->handle($this->awa->fresh());

        $this->get(route('clients.card.phone', $token))
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertSeeInOrder(['Awa Dossou', (string) $this->awa->code, 'Membre depuis décembre 2026'])
            ->assertSee('data-ng-qr="'.route('clients.card.phone', $token).'"', false)
            ->assertDontSee('/photo?v=', false);

        $this->get(route('clients.card.phone', str_repeat('a', 26)))->assertNotFound()->assertSee('Carte introuvable');
    });

    it('suit une fusion et s\'éteint quand la fiche est archivée', function (): void {
        $token = app(IssueCardToken::class)->handle($this->koffi);
        app(MergeClients::class)->handle($this->awa, $this->koffi->fresh());

        $this->get(route('clients.card.phone', $token))->assertOk()->assertSee('Awa Dossou')->assertDontSee('Koffi');

        $mariam = app(IssueCardToken::class)->handle($this->mariam);
        app(ArchiveClient::class)->handle($this->mariam);
        $this->get(route('clients.card.phone', $mariam))->assertNotFound();
    });

    it('est reconnue au scan, comme le code-barres', function (): void {
        $token = app(IssueCardToken::class)->handle($this->awa);
        $this->actingAs($this->reception);

        expect(app(Clients::class)->find(route('clients.card.phone', $token))?->id)->toBe($this->awa->id)
            ->and(app(ScanLookup::class)->lookup(route('clients.card.phone', $token))->name)->toBe('Awa Dossou')
            ->and(app(ScanLookup::class)->lookup(mb_strtoupper(route('clients.card.phone', $token)))->name)->toBe('Awa Dossou')
            ->and(app(Clients::class)->find('https://ailleurs.example.test/carte/'.str_repeat('b', 26)))->toBeNull();
    });
});

describe('fiche, journal et liste', function (): void {
    it('montre la carte sur la fiche, avec la dernière remise', function (): void {
        Livewire::actingAs($this->reception)->test(ClientCardPanel::class, ['personId' => $this->awa->id])
            ->assertSeeInOrder(['Carte de membre', 'Modèle du club', 'Pas encore imprimée ni envoyée', 'Imprimer', 'WhatsApp'])
            ->assertSeeHtml(route('clients.cards', ['c' => $this->awa->public_id]))
            ->assertDontSeeHtml('x-show="photo"')
            ->call('sent')
            ->assertSee('Envoyée sur WhatsApp le 10 déc. 2026');

        cardPrint([$this->awa], CardMethod::Sheet, $this->branch->id);
        Livewire::actingAs($this->reception)->test(ClientCardPanel::class, ['personId' => $this->awa->id])
            ->assertSee('Imprimée le 10 déc. 2026 (planche A4)');

        Livewire::actingAs($this->coach)->test(ClientCardPanel::class, ['personId' => $this->awa->id])->assertForbidden();
        Livewire::actingAs($this->coach)->test(ClientForm::class, ['client' => $this->awa->public_id])->assertDontSee('Carte de membre');
        Livewire::actingAs($this->reception)->test(ClientForm::class, ['client' => $this->awa->public_id])->assertSee('Carte de membre');
    });

    it('écrit les remises au journal et les garde à la fusion', function (): void {
        cardPrint([$this->koffi], CardMethod::Card, $this->branch->id);
        cardPrint([$this->koffi], CardMethod::WhatsApp, $this->branch->id);
        app(MergeClients::class)->handle($this->awa, $this->koffi->fresh());

        $this->actingAs($this->reception);
        $texts = array_column(app(ClientJournalFeed::class)->rows($this->awa->fresh(), ClientJournalFeed::RECORD, 20), 'text');
        expect($texts)->toContain('Carte imprimée (carte PVC)')
            ->and($texts)->toContain('Carte envoyée sur WhatsApp')
            ->and(CardDelivery::query()->where('person_id', $this->awa->id)->count())->toBe(2);
    });

    it('propose les cartes dans la barre de sélection de la liste', function (): void {
        Livewire::actingAs($this->reception)->test(ClientList::class)
            ->assertSeeHtml('\/admin\/clients\/cartes\' + \'?c=\' + sel.join')
            ->assertSee('Cartes');
    });
});
