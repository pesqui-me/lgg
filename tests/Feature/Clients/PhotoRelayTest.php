<?php

declare(strict_types=1);

use App\Modules\Clients\Actions\ClosePhotoRelay;
use App\Modules\Clients\Actions\CollectRelayedPhoto;
use App\Modules\Clients\Actions\OpenPhotoRelay;
use App\Modules\Clients\Actions\ReceiveRelayedPhoto;
use App\Modules\Clients\Enums\RelayState;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\PhotoRelay;
use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->withoutVite();
    app()->setLocale('fr');
    Storage::fake('local');
    useLicence(['max_branches' => 1]);
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $this->reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Exemple', 'accueil@example.test', Role::Reception, $this->branch->id));
});

function relayJpeg(int $width = 2400, int $height = 1800, string $type = 'jpeg'): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 120, 140, 90));
    ob_start();
    $type === 'gif' ? imagegif($image) : imagejpeg($image);

    return (string) ob_get_clean();
}

it('ouvre un lien de 10 minutes, un seul à la fois par membre, et efface les liens oubliés', function (): void {
    // L'horloge est figée : sinon une seconde peut passer entre l'ouverture et la lecture (599 au lieu de 600).
    $this->freezeTime();
    $open = app(OpenPhotoRelay::class);
    $other = app(InviteStaff::class)->handle(new NewStaff('Koffi Démo', 'koffi@example.test', Role::Reception, $this->branch->id));

    $forgotten = $open->handle($other->id, 'Ancien', 'Lien')['relay'];
    $this->travel(2)->hours();
    $recent = $open->handle($other->id, 'Récent', 'Lien')['relay'];

    ['relay' => $first, 'token' => $token] = $open->handle($this->reception->id, 'Awa', 'Dossou');
    expect($token)->toHaveLength(40)
        ->and($first->token_hash)->toBe(hash('sha256', $token))
        ->and($first->client_label)->toBe('Awa D.')
        ->and($first->staff_label)->toBe('Aïcha E.')
        ->and($first->secondsLeft())->toBe(600)
        ->and($first->state())->toBe(RelayState::Waiting)
        ->and(PhotoRelay::query()->find($forgotten->id))->toBeNull()
        ->and(PhotoRelay::query()->find($recent->id))->not->toBeNull();

    $second = $open->handle($this->reception->id)['relay'];
    expect(PhotoRelay::query()->find($first->id))->toBeNull()
        ->and($second->client_label)->toBe('');

    $this->travel(10)->minutes();
    expect($second->fresh()?->state())->toBe(RelayState::Expired);
});

it('garde le prénom et l\'initiale du nom, rien de plus', function (): void {
    expect(OpenPhotoRelay::shortName('Awa Dossou'))->toBe('Awa D.')
        ->and(OpenPhotoRelay::shortName('  Jean-Paul  de la   fontaine '))->toBe('Jean-Paul F.')
        ->and(OpenPhotoRelay::shortName('Awa'))->toBe('Awa')
        ->and(OpenPhotoRelay::shortName('   '))->toBe('');
});

it('reçoit une seule photo, réduite et réencodée, tant que le lien est valable', function (): void {
    ['relay' => $relay, 'token' => $token] = app(OpenPhotoRelay::class)->handle($this->reception->id, 'Awa', 'Dossou');
    $receive = app(ReceiveRelayedPhoto::class);

    expect(fn () => $receive->handle($token, relayJpeg(type: 'gif')))->toThrow(ClientRefused::class)
        ->and(fn () => $receive->handle($token, relayJpeg(120, 120)))->toThrow(ClientRefused::class)
        ->and($relay->fresh()?->state())->toBe(RelayState::Waiting);

    $receive->handle($token, relayJpeg());
    $relay = $relay->fresh();
    expect($relay?->state())->toBe(RelayState::Received);
    $stored = (string) Storage::disk('local')->get((string) $relay?->photo_path);
    expect(getimagesizefromstring($stored))->toMatchArray([0 => 1600, 1 => 1200, 2 => IMAGETYPE_JPEG])
        ->and(fn () => $receive->handle($token, relayJpeg()))->toThrow(ClientRefused::class);

    ['token' => $late] = app(OpenPhotoRelay::class)->handle($this->reception->id);
    $this->travel(11)->minutes();
    expect(fn () => $receive->handle($late, relayJpeg()))->toThrow(ClientRefused::class)
        ->and(fn () => $receive->handle(str_repeat('a', 40), relayJpeg()))->toThrow(ClientRefused::class);
});

it('rend la photo au poste une seule fois, puis efface le fichier', function (): void {
    ['relay' => $relay, 'token' => $token] = app(OpenPhotoRelay::class)->handle($this->reception->id, 'Awa', 'Dossou');
    $collect = app(CollectRelayedPhoto::class);
    expect(fn () => $collect->handle($relay))->toThrow(ClientRefused::class);

    app(ReceiveRelayedPhoto::class)->handle($token, relayJpeg(800, 600));
    $path = (string) $relay->fresh()?->photo_path;
    $contents = $collect->handle($relay);

    expect(getimagesizefromstring($contents)[0] ?? null)->toBe(800)
        ->and(Storage::disk('local')->exists($path))->toBeFalse()
        ->and($relay->fresh()?->state())->toBe(RelayState::Collected)
        ->and(fn () => $collect->handle($relay))->toThrow(ClientRefused::class);
});

it('éteint un lien et efface la photo qui n\'a pas été récupérée', function (): void {
    ['relay' => $relay, 'token' => $token] = app(OpenPhotoRelay::class)->handle($this->reception->id);
    app(ReceiveRelayedPhoto::class)->handle($token, relayJpeg(800, 600));
    $path = (string) $relay->fresh()?->photo_path;

    app(ClosePhotoRelay::class)->handle($relay->fresh() ?? $relay);

    expect(PhotoRelay::query()->count())->toBe(0)
        ->and(Storage::disk('local')->exists($path))->toBeFalse();
});

it('fait le parcours complet : le poste ouvre le lien, le téléphone envoie, le poste récupère', function (): void {
    // Horloge figée, comme plus haut : une seconde peut passer avant la réponse (599 au lieu de 600).
    $this->freezeTime();

    $response = $this->actingAs($this->reception)
        ->postJson(route('clients.relay.open'), ['first_name' => 'Awa', 'last_name' => 'Dossou'])
        ->assertCreated()
        ->assertJsonPath('label', 'Awa D.')
        ->assertJsonPath('seconds', 600);
    $id = (string) $response->json('id');
    $url = (string) $response->json('url');
    expect($url)->toMatch('#/photo/[A-Za-z0-9]{40}$#');
    $this->getJson(route('clients.relay.show', $id))->assertOk()->assertJsonPath('state', 'waiting');

    // Le téléphone du collègue n'a pas de compte.
    auth()->logout();
    $this->get($url)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('Awa D.')
        ->assertSee('Demandée par Aïcha E.')
        ->assertDontSee('Dossou');
    $this->post($url, ['photo' => UploadedFile::fake()->image('photo.jpg', 900, 1200)])->assertOk()->assertJson(['ok' => true]);
    $this->get($url)->assertOk()->assertSee('Photo déjà envoyée');
    $this->postJson($url, ['photo' => UploadedFile::fake()->image('photo.jpg', 900, 1200)])->assertStatus(410);
    $this->get('/photo/'.str_repeat('Z', 40))->assertNotFound()->assertSee('Ce lien a expiré');

    $this->actingAs($this->reception);
    $this->getJson(route('clients.relay.show', $id))->assertJsonPath('state', 'received');
    $this->get(route('clients.relay.image', $id))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(route('clients.relay.image', $id))->assertStatus(410);
});

it('réserve les liens à l\'équipe qui gère les clients, chacun les siens', function (): void {
    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));
    $colleague = app(InviteStaff::class)->handle(new NewStaff('Koffi Démo', 'koffi@example.test', Role::Reception, $this->branch->id));

    $this->postJson(route('clients.relay.open'))->assertUnauthorized();
    $this->actingAs($coach)->postJson(route('clients.relay.open'))->assertForbidden();

    $id = (string) $this->actingAs($this->reception)->postJson(route('clients.relay.open'))->assertCreated()->json('id');
    $this->actingAs($colleague)->getJson(route('clients.relay.show', $id))->assertNotFound();
    $this->actingAs($colleague)->deleteJson(route('clients.relay.close', $id))->assertNotFound();

    $this->actingAs($this->reception)->deleteJson(route('clients.relay.close', $id))->assertNoContent();
    expect(PhotoRelay::query()->count())->toBe(0);
});
