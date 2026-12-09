<?php

declare(strict_types=1);

use App\Modules\Licensing\Licence;
use App\Modules\Licensing\LicenceVerifier;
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
