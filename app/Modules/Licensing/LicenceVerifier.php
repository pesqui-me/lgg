<?php

declare(strict_types=1);

namespace App\Modules\Licensing;

use App\Modules\Licensing\Data\LicencePayload;
use App\Modules\Licensing\Exceptions\InvalidLicence;
use JsonException;

/**
 * Vérifie une clé « <payload base64url>.<signature base64url> » signée en Ed25519.
 * L'application ne détient que la clé publique ; la clé privée reste chez l'éditeur.
 */
final readonly class LicenceVerifier
{
    public function __construct(private string $publicKeyBase64) {}

    public function verify(string $key): LicencePayload
    {
        $publicKey = base64_decode($this->publicKeyBase64, true);
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            throw InvalidLicence::missingPublicKey();
        }

        $parts = explode('.', trim($key));
        if (count($parts) !== 2) {
            throw InvalidLicence::malformed();
        }

        $payload = self::base64UrlDecode($parts[0]);
        $signature = self::base64UrlDecode($parts[1]);

        if ($payload === null || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw InvalidLicence::malformed();
        }

        if (! sodium_crypto_sign_verify_detached($signature, $payload, $publicKey)) {
            throw InvalidLicence::badSignature();
        }

        try {
            $data = json_decode($payload, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw InvalidLicence::malformed();
        }

        if (! is_array($data)) {
            throw InvalidLicence::malformed();
        }

        return LicencePayload::fromArray($data);
    }

    private static function base64UrlDecode(string $value): ?string
    {
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
