<?php

declare(strict_types=1);

use App\Modules\Catalog\Actions\CreateOffer;
use App\Modules\Catalog\Data\DurationInput;
use App\Modules\Catalog\Data\OfferInput;
use App\Modules\Catalog\Enums\DurationUnit;
use App\Modules\Catalog\Enums\OfferKind;
use App\Modules\Catalog\Models\OfferDuration;
use App\Modules\Licensing\Licence;
use App\Modules\Licensing\LicenceVerifier;
use App\Modules\Sales\Actions\OpenCashSession;
use App\Modules\Sales\Models\CashSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Unit');
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature');

/**
 * Signe une clé comme le ferait le générateur de l'éditeur (hors application).
 *
 * @param  array<string, mixed>  $payload
 */
function signLicence(array $payload, string $secretKey): string
{
    $json = json_encode($payload, JSON_THROW_ON_ERROR);
    $encode = fn (string $v): string => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');

    return $encode($json).'.'.$encode(sodium_crypto_sign_detached($json, $secretKey));
}

/**
 * @param  array<string, mixed>  $overrides
 */
function makeLicence(array $overrides = [], ?string $key = null, string $installation = 'inst-1'): Licence
{
    $pair = sodium_crypto_sign_keypair();
    $payload = array_merge([
        'installation_id' => 'inst-1',
        'domain' => 'letsgogyms.com',
        'modules' => ['referral', 'shop'],
        'max_branches' => 2,
        'expires_on' => '2027-12-31',
    ], $overrides);

    return new Licence(
        new LicenceVerifier(base64_encode(sodium_crypto_sign_publickey($pair))),
        $key ?? signLicence($payload, sodium_crypto_sign_secretkey($pair)),
        $installation,
        15,
    );
}

/**
 * Installe une licence de test (2 succursales par défaut) dans le conteneur.
 *
 * @param  array<string, mixed>  $overrides
 */
function useLicence(array $overrides = []): Licence
{
    $licence = makeLicence($overrides);
    app()->instance(Licence::class, $licence);

    return $licence;
}

/**
 * Une offre en vente avec une seule durée, comme la caisse et le site la voient. Rend la durée :
 * son public_id est ce que les ventes et les droits d'accès retiennent, son code est généré
 * depuis le nom (« Mensuel » → MENSUEL).
 *
 * @param  array<int, string>  $prices  succursale => montant
 */
function offerOnSale(
    string $name,
    OfferKind $kind,
    array $prices,
    ?int $value = null,
    ?DurationUnit $unit = null,
    ?int $sessions = null,
    bool $public = true,
    bool $allBranches = false,
    array $names = [],
): OfferDuration {
    $offer = app(CreateOffer::class)->handle(new OfferInput(
        ['fr' => $name] + $names,
        $kind,
        [new DurationInput($value, $unit, $sessions, $prices)],
        allBranchesAccess: $allBranches,
        isPublic: $public,
    ));

    return $offer->durations()->firstOrFail();
}

/**
 * Les morceaux apparaissent dans cet ordre dans le HTML (après un call() Livewire, lire $component->html()).
 *
 * @param  list<string>  $parts
 */
function seesInOrder(string $html, array $parts): void
{
    $at = 0;
    foreach ($parts as $part) {
        $found = mb_strpos($html, e($part), $at);
        expect($found)->not->toBeFalse('« '.$part.' » manque après la position '.$at);
        $at = (int) $found + mb_strlen(e($part));
    }
}

/** Ouvre la caisse d'une personne (Ma caisse) : sans caisse ouverte, l'accueil n'encaisse pas d'espèces. */
function openDrawer(int $staffId, int $branchId, int $floatMinor = 0): CashSession
{
    return app(OpenCashSession::class)->handle($branchId, null, $staffId, $floatMinor);
}
