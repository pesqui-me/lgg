<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\ChangeClientPhoto;
use App\Modules\Clients\Actions\MergeClients;
use App\Modules\Clients\Actions\RegisterClient;
use App\Modules\Clients\Actions\RemoveClientPhoto;
use App\Modules\Clients\Contracts\Clients;
use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Livewire\ClientForm;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Shell\Queries\ScanLookup;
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
    $this->awa = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'));
});

function photoBytes(int $width = 800, int $height = 600, string $type = 'jpeg'): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 120, 60));
    ob_start();
    match ($type) {
        'png' => imagepng($image),
        'gif' => imagegif($image),
        default => imagejpeg($image),
    };

    return (string) ob_get_clean();
}

it('range la photo en carré de 400 px sur le disque privé, sous un nom imprévisible', function (): void {
    $person = app(ChangeClientPhoto::class)->handle($this->awa, photoBytes(800, 600));

    expect($person->photo_path)->toStartWith('clients/photos/'.$person->public_id.'/')
        ->and($person->photo_path)->toEndWith('.jpg')
        ->and(strlen(basename((string) $person->photo_path)))->toBe(44)
        ->and($person->photo_at)->not->toBeNull();
    Storage::disk('local')->assertExists((string) $person->photo_path);
    $size = getimagesizefromstring((string) Storage::disk('local')->get((string) $person->photo_path));
    expect($size)->not->toBeFalse()
        ->and([$size[0] ?? 0, $size[1] ?? 0, $size[2] ?? 0])->toBe([400, 400, IMAGETYPE_JPEG]);
});

it('remplace l\'ancienne photo, puis la retire', function (): void {
    $first = (string) app(ChangeClientPhoto::class)->handle($this->awa, photoBytes())->photo_path;
    $second = (string) app(ChangeClientPhoto::class)->handle($this->awa->fresh(), photoBytes(600, 900, 'png'))->photo_path;

    expect($second)->not->toBe($first);
    Storage::disk('local')->assertMissing($first);
    Storage::disk('local')->assertExists($second);

    $person = app(RemoveClientPhoto::class)->handle($this->awa->fresh());
    expect($person->photo_path)->toBeNull()->and($person->photo_at)->toBeNull();
    Storage::disk('local')->assertMissing($second);
});

it('refuse ce qui n\'est pas une photo, une image trop petite ou une fiche fusionnée', function (): void {
    $change = app(ChangeClientPhoto::class);

    expect(fn () => $change->handle($this->awa, 'pas une image'))->toThrow(ClientRefused::class, 'n\'a pas pu être lue')
        ->and(fn () => $change->handle($this->awa, photoBytes(400, 400, 'gif')))->toThrow(ClientRefused::class, 'n\'a pas pu être lue')
        ->and(fn () => $change->handle($this->awa, photoBytes(120, 300)))->toThrow(ClientRefused::class, 'trop petite');

    $double = app(RegisterClient::class)->handle(new ClientInput('Awa', 'Démo', '+229 01 97 00 00 01'), confirmedNotDuplicate: true);
    app(MergeClients::class)->handle($this->awa, $double);
    expect(fn () => $change->handle($double->fresh(), photoBytes()))->toThrow(ClientRefused::class);
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('ne sert la photo qu\'à l\'équipe connectée', function (): void {
    app(ChangeClientPhoto::class)->handle($this->awa, photoBytes());
    $url = (string) app(Clients::class)->find((string) $this->awa->code)?->photoUrl;
    expect($url)->toContain('/admin/clients/'.$this->awa->public_id.'/photo?v=');

    $this->get($url)->assertRedirect();

    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    $this->actingAs($coach)->get($url)
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->actingAs($coach)->get(route('clients.photo', ['client' => 'inconnu']))->assertNotFound();
});

it('montre la photo au scan, et « sans photo » quand il n\'y en a pas', function (): void {
    $reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $this->actingAs($reception);
    app(BranchContext::class)->set($this->branch->id);

    $card = app(ScanLookup::class)->lookup((string) $this->awa->code);
    expect($card->photoUrl)->toBeNull();
    $html = view('shell::partials.scan-card', ['card' => $card])->render();
    expect($html)->toContain('Sans photo');

    app(ChangeClientPhoto::class)->handle($this->awa, photoBytes());
    $card = app(ScanLookup::class)->lookup((string) $this->awa->code);
    expect($card->photoUrl)->toContain('/photo?v=');
    $html = view('shell::partials.scan-card', ['card' => $card])->render();
    expect($html)->toContain((string) $card->photoUrl)->not->toContain('Sans photo');
});

it('change et retire la photo depuis la fiche, sauf pour le coach', function (): void {
    $reception = app(InviteStaff::class)->handle(new NewStaff('Accueil Démo', 'accueil@example.test', Role::Reception, $this->branch->id));
    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    app(BranchContext::class)->set($this->branch->id);

    Livewire::actingAs($reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
        ->assertSee('Sans photo')
        ->set('photo', UploadedFile::fake()->image('photo.jpg', 640, 640))
        ->call('savePhoto')
        ->assertHasNoErrors()
        ->assertDispatched('ng-photo-changed')
        ->assertSet('photo', null);
    expect($this->awa->fresh()?->photo_path)->not->toBeNull();

    Livewire::actingAs($coach)->test(ClientForm::class, ['client' => $this->awa->public_id])
        ->set('photo', UploadedFile::fake()->image('photo.jpg', 640, 640))
        ->call('savePhoto')
        ->assertForbidden();

    Livewire::actingAs($reception)->test(ClientForm::class, ['client' => $this->awa->public_id])
        ->call('removePhoto')
        ->assertDispatched('ng-photo-changed', url: null);
    expect($this->awa->fresh()?->photo_path)->toBeNull();
});
