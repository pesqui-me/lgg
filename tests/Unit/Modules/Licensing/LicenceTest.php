<?php

declare(strict_types=1);

use App\Modules\Licensing\Enums\LicenceState;
use App\Modules\Licensing\Enums\Module;
use App\Modules\Licensing\Licence;
use App\Modules\Licensing\LicenceVerifier;
use Carbon\CarbonImmutable;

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

it('accepte une clé signée et ouvre ses modules', function (): void {
    $licence = makeLicence();

    expect($licence->state(CarbonImmutable::parse('2027-06-01')))->toBe(LicenceState::Active)
        ->and($licence->allows(Module::Referral))->toBeTrue()
        ->and($licence->allows(Module::Biometrics))->toBeFalse()
        ->and($licence->maxBranches())->toBe(2);
});

it('laisse toujours passer le cœur', function (): void {
    $licence = makeLicence(key: 'clé-bidon');

    expect($licence->state())->toBe(LicenceState::Invalid)
        ->and($licence->allows(Module::Sales))->toBeTrue()
        ->and($licence->allows(Module::Referral))->toBeFalse();
});

it('refuse une clé modifiée', function (): void {
    $pair = sodium_crypto_sign_keypair();
    $key = signLicence(['installation_id' => 'inst-1', 'domain' => 'x.com', 'modules' => [], 'max_branches' => 1, 'expires_on' => '2027-01-01'], sodium_crypto_sign_secretkey($pair));
    [$payload, $signature] = explode('.', $key);
    $tampered = rtrim(strtr(base64_encode((string) json_encode(['installation_id' => 'inst-1', 'domain' => 'x.com', 'modules' => ['referral'], 'max_branches' => 9, 'expires_on' => '2099-01-01'])), '+/', '-_'), '=');

    $licence = new Licence(new LicenceVerifier(base64_encode(sodium_crypto_sign_publickey($pair))), $tampered.'.'.$signature, 'inst-1', 15);

    expect($licence->state())->toBe(LicenceState::Invalid);
});

it("refuse la clé d'une autre installation", function (): void {
    expect(makeLicence(installation: 'inst-2')->state())->toBe(LicenceState::Invalid);
});

it('passe en grâce puis en lecture seule après la date de fin', function (): void {
    $licence = makeLicence(['expires_on' => '2027-01-31']);

    expect($licence->state(CarbonImmutable::parse('2027-01-31')))->toBe(LicenceState::Active)
        ->and($licence->state(CarbonImmutable::parse('2027-02-15')))->toBe(LicenceState::Grace)
        ->and($licence->state(CarbonImmutable::parse('2027-02-16')))->toBe(LicenceState::ReadOnly)
        ->and(LicenceState::ReadOnly->allowsWrites())->toBeFalse();
});

it('reconnaît le domaine et ses sous-domaines', function (): void {
    $licence = makeLicence();

    expect($licence->coversDomain('letsgogyms.com'))->toBeTrue()
        ->and($licence->coversDomain('gestion.letsgogyms.com'))->toBeTrue()
        ->and($licence->coversDomain('evil-letsgogyms.com'))->toBeFalse();
});
