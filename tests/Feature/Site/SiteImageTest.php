<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Site\Actions\RemoveSiteImage;
use App\Modules\Site\Actions\StoreSiteImage;
use App\Modules\Site\Enums\ImageSlot;
use App\Modules\Site\Exceptions\ImageRefused;
use App\Modules\Site\Livewire\ImageStudio;
use App\Modules\Site\Models\SiteImage;
use App\Modules\Site\Support\WebpRenderer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->withoutVite();
    Storage::fake('public');
    $this->branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo', 'Calavi'));
});

it('recadre au centre aux proportions de l\'emplacement', function (): void {
    expect(WebpRenderer::centerCrop(2000, 2000, [16, 9]))->toBe([0, 437, 2000, 1125])
        ->and(WebpRenderer::centerCrop(1600, 900, [1, 1]))->toBe([350, 0, 900, 900])
        ->and(WebpRenderer::centerCrop(1000, 1500, [4, 5]))->toBe([0, 125, 1000, 1250]);
});

it('produit des WebP aux largeurs de l\'emplacement sans jamais agrandir', function (): void {
    $image = app(StoreSiteImage::class)->handle(ImageSlot::Hero, UploadedFile::fake()->image('h1.png', 1672, 941));

    expect(array_keys($image->variants))->toBe([1600, 1280, 768])
        ->and($image->width)->toBe(1600)
        ->and($image->height)->toBe(900);
    foreach ($image->variants as $path) {
        Storage::disk('public')->assertExists($path);
        expect(substr((string) Storage::disk('public')->get($path), 8, 4))->toBe('WEBP');
    }
});

it('garde la pleine largeur quand elle dépasse nettement la plus grande retenue', function (): void {
    $image = app(StoreSiteImage::class)->handle(ImageSlot::Club, UploadedFile::fake()->image('c.png', 1584, 1056), $this->branch->id);

    expect(array_keys($image->variants))->toBe([1584, 800]);
});

it('remplace l\'ancienne image et supprime ses fichiers', function (): void {
    $store = app(StoreSiteImage::class);
    $first = $store->handle(ImageSlot::Club, UploadedFile::fake()->image('a.jpg', 1200, 800), $this->branch->id);
    $second = $store->handle(ImageSlot::Club, UploadedFile::fake()->image('b.jpg', 1200, 800), $this->branch->id);

    expect(SiteImage::query()->count())->toBe(1)
        ->and($second->key)->toBe('club:'.$this->branch->id);
    foreach ($first->variants as $path) {
        Storage::disk('public')->assertMissing($path);
    }

    app(RemoveSiteImage::class)->handle($second->key);
    expect(SiteImage::query()->count())->toBe(0);
    foreach ($second->variants as $path) {
        Storage::disk('public')->assertMissing($path);
    }
});

it('refuse une image trop petite, illisible ou pour un club inconnu', function (): void {
    $store = app(StoreSiteImage::class);

    expect(fn () => $store->handle(ImageSlot::About, UploadedFile::fake()->image('p.png', 500, 400)))->toThrow(ImageRefused::class)
        ->and(fn () => $store->handle(ImageSlot::About, UploadedFile::fake()->createWithContent('x.png', 'pas une image')))->toThrow(ImageRefused::class)
        ->and(fn () => $store->handle(ImageSlot::Club, UploadedFile::fake()->image('c.png', 1200, 800), 999))->toThrow(ImageRefused::class);
});

it('affiche les images sur le site public', function (): void {
    $store = app(StoreSiteImage::class);
    $hero = $store->handle(ImageSlot::Hero, UploadedFile::fake()->image('h.png', 1920, 1080));
    $club = $store->handle(ImageSlot::Club, UploadedFile::fake()->image('c.png', 900, 600), $this->branch->id);

    $this->get('/?lang=fr')->assertOk()
        ->assertSee(Storage::disk('public')->url($hero->variants[1920]))
        ->assertSee(Storage::disk('public')->url($club->variants[800]))
        ->assertSee('og:image', false);
    $this->get('/clubs/cal?lang=fr')->assertOk()->assertSee(Storage::disk('public')->url($club->variants[800]));
});

it('laisse le Studio téléverser une image, réservé à qui gère le site', function (): void {
    $owner = app(InviteStaff::class)->handle(new NewStaff('Propriétaire Démo', 'owner@example.test', Role::Owner));
    $coach = app(InviteStaff::class)->handle(new NewStaff('Coach Démo', 'coach@example.test', Role::Coach, $this->branch->id));

    Livewire::actingAs($owner)->test(ImageStudio::class)
        ->set('files.club-'.$this->branch->id, UploadedFile::fake()->image('c.png', 1200, 800))
        ->assertHasNoErrors()
        ->assertSet('savedSlot', 'club-'.$this->branch->id)
        ->assertSee('Club Démo Calavi');
    expect(SiteImage::query()->where('key', 'club:'.$this->branch->id)->exists())->toBeTrue();

    Livewire::actingAs($owner)->test(ImageStudio::class)
        ->set('files.about', UploadedFile::fake()->image('p.png', 400, 300))
        ->assertHasErrors('files.about');

    Livewire::actingAs($coach)->test(ImageStudio::class)->assertForbidden();
});
