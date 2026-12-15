<?php

declare(strict_types=1);

use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Clients\Actions\AddClientDocument;
use App\Modules\Clients\Actions\AddClientNote;
use App\Modules\Clients\Actions\ArchiveClient;
use App\Modules\Clients\Actions\AssignConvention;
use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\EraseClient;
use App\Modules\Clients\Actions\IssueCardToken;
use App\Modules\Clients\Actions\RecordCardDelivery;
use App\Modules\Clients\Actions\RecordClientConsent;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\RestoreClient;
use App\Modules\Clients\Actions\SaveConvention;
use App\Modules\Clients\Actions\SaveTag;
use App\Modules\Clients\Actions\SetClientTags;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\ConventionInput;
use App\Modules\Clients\Enums\CardMethod;
use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Enums\ConsentSource;
use App\Modules\Clients\Enums\DocumentKind;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientEraseDialog;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Clients\Models\CardDelivery;
use App\Modules\Clients\Models\ClientConsent;
use App\Modules\Clients\Models\ClientDocument;
use App\Modules\Clients\Models\ClientImport;
use App\Modules\Clients\Models\ClientImportRow;
use App\Modules\Clients\Models\ClientNote;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Queries\ClientJournalFeed;
use App\Modules\Entitlements\Actions\PauseEntitlement;
use App\Modules\Entitlements\Enums\PauseReason;
use App\Modules\Entitlements\Models\Entitlement;
use App\Modules\Entitlements\Models\EntitlementEvent;
use App\Modules\Entitlements\Models\EntitlementPause;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Permission;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use App\Modules\Payments\Models\Payment;
use App\Modules\Sales\Actions\AddSalePayment;
use App\Modules\Sales\Actions\RecordSale;
use App\Modules\Sales\Actions\RefundSale;
use App\Modules\Sales\Data\NewSale;
use App\Modules\Sales\Data\PaymentInput;
use App\Modules\Sales\Data\SaleLineInput;
use App\Modules\Sales\Enums\PaymentMethod;
use App\Modules\Sales\Models\Sale;
use App\Modules\Site\Models\SiteOrder;
use App\Support\Branches\BranchContext;
use App\Support\Clients\ClientErasure;
use App\Support\Money\Money;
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
    app(UpdateSetting::class)->handle('clients.code_prefix', 'LG', SettingScope::Organization);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->director = app(InviteStaff::class)->handle(new NewStaff('Direction Démo', 'direction@example.test', Role::Director));
    $this->manager = app(InviteStaff::class)->handle(new NewStaff('Gérant Démo', 'gerant@example.test', Role::Manager, $this->branch->id));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);
    $this->monthly = offerOnSale('Mensuel', OfferKind::Membership, [$this->branch->id => '15000'], 1, DurationUnit::Month);

    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Dossou', '+229 01 97 00 00 01', email: 'awa@example.test'), $this->reception->id);
    $this->koffi = app(RegisterClient::class)->handle(new ClientInput('Koffi', 'Mensah', '+229 01 97 00 00 02'), $this->reception->id);
});

afterEach(fn () => CarbonImmutable::setTestNow());

/** Un portrait dessiné (aucune vraie personne). */
function eraseJpeg(): string
{
    $image = imagecreatetruecolor(600, 600);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 226, 214, 233));
    imagefilledellipse($image, 300, 260, 220, 260, (int) imagecolorallocate($image, 96, 64, 40));
    ob_start();
    imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

/** Une fiche bien remplie : photo, pièce, notes, convention, étiquette, carte, accord, ancien code. */
function eraseFill(object $test, Person $person): Person
{
    app(ChangeClientPhoto::class)->handle($person, eraseJpeg());
    app(AddClientDocument::class)->handle($person, DocumentKind::IdDocument, eraseJpeg(), null, CarbonImmutable::parse('2030-01-01'), $test->reception->id);
    app(AddClientNote::class)->handle($person, 'Genou fragile, éviter les sauts', false, $test->reception->id);
    $mj = app(SaveConvention::class)->handle(new ConventionInput('Ministère de la Justice', 'MJ', '#1d5fc4', false));
    app(AssignConvention::class)->handle($person, $mj, 'MAT-4521');
    app(SetClientTags::class)->handle($person, [app(SaveTag::class)->handle('Étudiant')->id]);
    app(IssueCardToken::class)->handle($person);
    app(RecordCardDelivery::class)->handle([$person], CardMethod::Sheet, $test->branch->id, $test->reception->id);
    app(RecordClientConsent::class)->handle($person, ConsentKind::OffersWhatsApp, true, ConsentSource::Desk, $test->reception->id);
    $person->forceFill(['birth_date' => '1994-03-08', 'emergency_name' => 'Rose Dossou', 'emergency_phone' => '+229 01 97 00 00 09', 'legacy_code' => '2004513687001'])->save();

    return $person->refresh();
}

/** Une vente du mensuel, payée en tout ou en partie. */
function eraseSell(object $test, Person $person, string $startsOn, int $paid = 15000): Sale
{
    return app(RecordSale::class)->handle(new NewSale($person->id, $test->branch->id,
        [new SaleLineInput($test->monthly->public_id, CarbonImmutable::parse($startsOn))],
        [new PaymentInput(PaymentMethod::Cash, $paid)]));
}

describe('effacement', function (): void {
    it('archiver n\'efface rien', function (): void {
        $awa = eraseFill($this, $this->awa);
        app(ArchiveClient::class)->handle($awa);

        $awa = Person::withTrashed()->findOrFail($awa->id);
        expect($awa->trashed())->toBeTrue()
            ->and($awa->isErased())->toBeFalse()
            ->and($awa->fullName())->toBe('Awa Dossou')
            ->and($awa->phone)->not->toBeNull()
            ->and(Storage::disk('local')->exists((string) $awa->photo_path))->toBeTrue()
            ->and(ClientNote::query()->where('person_id', $awa->id)->count())->toBe(1)
            ->and(ClientDocument::query()->where('person_id', $awa->id)->count())->toBe(1);

        app(RestoreClient::class)->handle($awa);
        expect($awa->refresh()->trashed())->toBeFalse();
    });

    it('retire identité et photo, garde le code, les ventes et les accords', function (): void {
        $awa = eraseFill($this, $this->awa);
        $photo = (string) $awa->photo_path;
        $document = (string) ClientDocument::query()->where('person_id', $awa->id)->value('path');
        // Un mois pris en octobre, fini et payé : il reste en comptabilité.
        $sale = eraseSell($this, $awa, '2026-10-01');
        $order = SiteOrder::query()->create([
            'code' => 'ABC234', 'branch_id' => $this->branch->id, 'offer_public_id' => $this->monthly->public_id, 'offer_code' => 'MENSUEL',
            'offer_name' => 'Mensuel', 'amount' => Money::of(15000, 'XOF'), 'customer_name' => 'Awa Dossou',
            'customer_email' => 'awa@example.test', 'customer_phone' => '+229 01 97 00 00 01', 'locale' => 'fr', 'paid_at' => now(),
            'person_id' => $awa->id,
        ]);
        $payment = Payment::query()->forceCreate([
            'branch_id' => $this->branch->id, 'amount_minor' => 15000, 'currency' => 'XOF', 'status' => 'succeeded', 'description' => 'Mensuel',
            'purpose' => 'site_order', 'purpose_reference' => 'ABC234', 'customer' => ['name' => 'Awa Dossou', 'email' => 'awa@example.test'],
            'expires_at' => now()->addHour(),
        ]);
        $order->forceFill(['payment_public_id' => $payment->public_id])->save();
        $import = ClientImport::query()->create(['file_name' => 'clients.csv', 'headers' => ['Nom', 'Téléphone'], 'header_line' => 1, 'mapping' => ['full_name' => 0, 'phone' => 1]]);
        $row = ClientImportRow::query()->create(['import_id' => $import->id, 'line' => 2, 'cells' => ['DOSSOU Awa', '0197000001'], 'outcome' => 'duplicate', 'detail' => 'Awa Dossou', 'person_id' => $awa->id]);

        $code = $awa->code;
        CarbonImmutable::setTestNow('2026-12-10 15:00:00');
        app(EraseClient::class)->handle($awa, $this->director->id);

        $awa = Person::withTrashed()->findOrFail($awa->id);
        expect($awa->isErased())->toBeTrue()
            ->and($awa->trashed())->toBeTrue()
            ->and($awa->erased_by)->toBe($this->director->id)
            ->and($awa->code)->toBe($code)
            ->and($awa->fullName())->toBe('Client effacé')
            ->and([$awa->first_name, $awa->last_name])->toBe(['', ''])
            ->and([$awa->phone, $awa->phone_key, $awa->email, $awa->birth_date, $awa->gender, $awa->photo_path, $awa->emergency_name, $awa->emergency_phone])->each->toBeNull()
            ->and([$awa->convention_id, $awa->convention_ref, $awa->legacy_code, $awa->card_token, $awa->notes])->each->toBeNull()
            ->and(Storage::disk('local')->exists($photo))->toBeFalse()
            ->and(Storage::disk('local')->exists($document))->toBeFalse()
            ->and(ClientNote::withTrashed()->where('person_id', $awa->id)->count())->toBe(0)
            ->and(ClientDocument::withTrashed()->where('person_id', $awa->id)->count())->toBe(0)
            ->and($awa->tags()->count())->toBe(0)
            ->and(CardDelivery::query()->where('person_id', $awa->id)->count())->toBe(0)
            ->and($row->refresh()->cells)->toBe([])
            ->and($row->detail)->toBeNull();

        // Restent : la vente, l'abonnement passé, les accords datés.
        expect(Sale::query()->withoutGlobalScope('branch')->findOrFail($sale->id)->person_id)->toBe($awa->id)
            ->and(Entitlement::query()->withoutGlobalScope('branch')->where('person_id', $awa->id)->count())->toBe(1)
            ->and(ClientConsent::query()->where('person_id', $awa->id)->count())->toBe(1);

        // Les commandes en ligne et leur paiement perdent les coordonnées, pas le montant.
        $order->refresh();
        expect([$order->customer_name, $order->customer_email, $order->customer_phone])->toBe(['', '', ''])
            ->and($order->amount->amountMinor)->toBe(15000)
            ->and($payment->refresh()->customer)->toBeNull()
            ->and($payment->amount_minor)->toBe(15000);

        // Le journal le dit, une seule fois ; plus moyen de remettre la fiche en service.
        $this->actingAs($this->director);
        $texts = array_column(app(ClientJournalFeed::class)->rows($awa, ClientJournalFeed::ALL, 50), 'text');
        expect($texts)->toContain('Données personnelles effacées')->not->toContain('Fiche archivée');
        expect(fn () => app(RestoreClient::class)->handle($awa))->toThrow(ClientRefused::class, 'effacées')
            ->and(fn () => app(EraseClient::class)->handle($awa, $this->director->id))->toThrow(ClientRefused::class, 'déjà effacées');
    });

    it('attend que l\'abonnement en cours et le reste à payer soient réglés', function (): void {
        app(UpdateSetting::class)->handle('sales.allow_credit', true, SettingScope::Branch, $this->branch->id);
        $sale = eraseSell($this, $this->koffi, '2026-12-01', 5000);
        $entitlement = Entitlement::query()->findOrFail($sale->lines[0]->entitlement_id);
        app(PauseEntitlement::class)->handle($entitlement, CarbonImmutable::parse('2026-12-12'), 10, 'Opéré du genou', code: PauseReason::Health);

        expect(app(ClientErasure::class)->blockers($this->koffi->id))->toBe([
            'Abonnement Mensuel · 1 mois en cours ou à venir : à arrêter ou rembourser d\'abord.',
            'Reste à payer : '.Money::of(10000, 'XOF')->format('fr').', à encaisser d\'abord.',
        ]);
        expect(fn () => app(EraseClient::class)->handle($this->koffi, $this->director->id))->toThrow(ClientRefused::class, 'Réglez d\'abord');
        expect($this->koffi->refresh()->fullName())->toBe('Koffi Mensah');

        app(AddSalePayment::class)->handle($sale, new PaymentInput(PaymentMethod::Cash, 10000));
        expect(app(ClientErasure::class)->blockers($this->koffi->id))->toHaveCount(1);

        // Remboursé, l'abonnement est annulé : plus rien ne s'oppose.
        app(RefundSale::class)->handle($sale->refresh()->load('payments'), PaymentMethod::Cash, 'Départ du client');
        expect(app(ClientErasure::class)->blockers($this->koffi->id))->toBe([]);
        app(EraseClient::class)->handle($this->koffi->refresh(), $this->director->id);
        $pause = EntitlementPause::query()->where('entitlement_id', $entitlement->id)->sole();
        expect($pause->reason)->toBeNull()
            ->and($pause->reason_code)->toBeNull()
            ->and($pause->medical)->toBeFalse()
            ->and(EntitlementEvent::query()->where('entitlement_id', $entitlement->id)->where('type', 'paused')->value('data'))->toBe(['from' => '2026-12-12', 'to' => '2026-12-21', 'days' => 10]);
    });
});

describe('écran', function (): void {
    it('est réservé à la direction', function (): void {
        expect(Permission::station())->not->toContain(Permission::ClientsErase);
        foreach ([$this->manager, $this->reception] as $staff) {
            Livewire::actingAs($staff)->test(ClientEraseDialog::class, ['personId' => $this->awa->id])->assertForbidden();
            Livewire::actingAs($staff)->test(ClientForm::class, ['client' => $this->awa->public_id])->assertDontSee('Effacer ses données');
        }
        Livewire::actingAs($this->director)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee('Effacer ses données')
            ->assertSeeLivewire(ClientEraseDialog::class);
    });

    it('montre ce qui part et ce qui reste, puis demande le code', function (): void {
        $dialog = Livewire::actingAs($this->director)->test(ClientEraseDialog::class, ['personId' => $this->awa->id])
            ->assertSee('Effacer les données de Awa Dossou ?')
            ->assertSee(['Nom et prénom', 'Ventes et paiements, pour la comptabilité', 'archiver n\'efface rien'])
            ->assertSee('Vérification des abonnements et des ventes')
            ->assertDontSee('Pour confirmer');

        // Le code suit l'identifiant de la fiche : on le lit plutôt que de le supposer.
        $code = $this->awa->code;
        $dialog->call('check')
            ->assertSee('Pour confirmer, tapez son code : '.$code)
            ->set('confirm', $this->koffi->code)->call('erase')
            ->assertHasErrors('confirm')
            ->assertSee('Tapez exactement le code '.$code.'.');
        expect($this->awa->refresh()->isErased())->toBeFalse();

        $dialog->set('confirm', ' '.mb_strtolower($code).' ')->call('erase')
            ->assertHasNoErrors()
            ->assertRedirect(route('clients.show', $this->awa->public_id));
        expect(Person::withTrashed()->findOrFail($this->awa->id)->isErased())->toBeTrue();

        // La fiche effacée : un bandeau daté et signé, plus de menu ni de fenêtre d'effacement.
        Livewire::actingAs($this->director)->test(ClientForm::class, ['client' => $this->awa->public_id])
            ->assertSee(['Client effacé', 'Données effacées le 10 décembre 2026 par Direction Démo.'])
            ->assertDontSee('Effacer ses données')
            ->assertDontSeeLivewire(ClientEraseDialog::class);
    });

    it('dit ce qu\'il faut régler d\'abord, sans proposer d\'effacer', function (): void {
        eraseSell($this, $this->koffi, '2026-12-01');

        Livewire::actingAs($this->director)->test(ClientEraseDialog::class, ['personId' => $this->koffi->id])
            ->call('check')
            ->assertSee('À régler d\'abord')
            ->assertSee('Abonnement Mensuel · 1 mois en cours ou à venir')
            ->assertDontSee('Pour confirmer')
            ->set('confirm', $this->koffi->code)->call('erase')
            ->assertHasErrors('confirm');
        expect($this->koffi->refresh()->isErased())->toBeFalse();
    });
});
