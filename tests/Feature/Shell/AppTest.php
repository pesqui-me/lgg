<?php

declare(strict_types=1);

use App\Modules\Identity\Actions\InviteStaff;
use App\Modules\Identity\Data\NewStaff;
use App\Modules\Identity\Enums\Role;
use App\Modules\Organization\Actions\CreateBranch;
use App\Modules\Organization\Actions\UpdateSetting;
use App\Modules\Organization\Data\NewBranch;
use App\Modules\Organization\Enums\SettingScope;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->withoutVite();
    useLicence(['max_branches' => 2]);
    app()->setLocale('fr');
    app(UpdateSetting::class)->handle('organization.name', 'Club Démo', SettingScope::Organization);
    app(UpdateSetting::class)->handle('organization.brand_color', '#f39000', SettingScope::Organization);
});

/** Couleur du pixel (x, y) d'une image PNG, en « #rrggbb ». */
function appPixel(string $png, int $x, int $y): string
{
    $image = imagecreatefromstring($png);
    expect($image)->not->toBeFalse();
    $rgb = imagecolorat($image, $x, $y);

    return sprintf('#%02x%02x%02x', ($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
}

it('décrit l\'application installable avec le nom et les icônes de l\'entreprise', function (): void {
    $response = $this->get('/manifest.webmanifest')->assertOk()->assertHeader('Content-Type', 'application/manifest+json');
    $manifest = $response->json();

    expect($manifest['name'])->toBe('Club Démo')
        ->and($manifest['start_url'])->toBe('/admin')
        ->and($manifest['scope'])->toBe('/')
        ->and($manifest['display'])->toBe('standalone')
        ->and($manifest['lang'])->toBe('fr')
        ->and(array_column($manifest['icons'], 'purpose'))->toBe(['any', 'any', 'maskable'])
        ->and(array_column($manifest['icons'], 'sizes'))->toBe(['192x192', '512x512', '512x512'])
        ->and($manifest['icons'][2]['src'])->toContain('/app-icon/maskable-512.png?v=');
});

it('dessine les icônes : le trait sur la couleur de la marque sans logo, le logo sur fond blanc sinon', function (): void {
    $plain = $this->get('/app-icon/192.png')->assertOk()->assertHeader('Content-Type', 'image/png')->getContent();
    expect(getimagesizefromstring((string) $plain))->toMatchArray([0 => 192, 1 => 192])
        ->and(appPixel((string) $plain, 4, 4))->toBe('#f39000');

    // Un logo large (300 × 100), noir.
    Storage::fake('public');
    $logo = imagecreatetruecolor(300, 100);
    imagefill($logo, 0, 0, (int) imagecolorallocate($logo, 29, 29, 27));
    ob_start();
    imagepng($logo);
    Storage::disk('public')->put('branding/logo.png', (string) ob_get_clean());
    app(UpdateSetting::class)->handle('organization.logo_path', 'branding/logo.png', SettingScope::Organization);

    $withLogo = (string) $this->get('/app-icon/maskable-512.png')->assertOk()->getContent();
    expect(getimagesizefromstring($withLogo))->toMatchArray([0 => 512, 1 => 512])
        ->and(appPixel($withLogo, 4, 4))->toBe('#ffffff')
        ->and(appPixel($withLogo, 256, 256))->toBe('#1d1d1b');

    $this->get('/app-icon/77.png')->assertNotFound();
    $this->get('/app-icon/maskable-180x.png')->assertNotFound();
});

it('sert le service worker et la page hors connexion', function (): void {
    $this->get('/sw.js')->assertOk()
        ->assertHeader('Service-Worker-Allowed', '/')
        ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
        ->assertSee('/hors-ligne', false);

    $this->get('/hors-ligne')->assertOk()
        ->assertSee(__('shell::shell.app.offline.title'))
        ->assertSee('Club Démo');
});

it('relie le manifeste et l\'icône d\'écran d\'accueil sur les pages du personnel et de connexion', function (): void {
    $branch = app(CreateBranch::class)->handle(new NewBranch('CAL', 'Club Démo Calavi', 'Africa/Porto-Novo'));
    $reception = app(InviteStaff::class)->handle(new NewStaff('Aïcha Démo', 'accueil@example.test', Role::Reception, $branch->id));

    $this->get(route('login'))->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee('apple-touch-icon', false);

    $this->actingAs($reception)->get('/admin')->assertOk()
        ->assertSee('rel="manifest"', false)
        ->assertSee(__('shell::shell.app.install'));
});
