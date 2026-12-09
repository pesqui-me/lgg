<?php

declare(strict_types=1);

namespace App\Modules\Licensing;

use App\Modules\Licensing\Data\LicencePayload;
use App\Modules\Licensing\Enums\LicenceState;
use App\Modules\Licensing\Enums\Module;
use App\Modules\Licensing\Exceptions\InvalidLicence;
use Carbon\CarbonImmutable;

/**
 * État de la licence de cette installation.
 *
 * Point d'entrée de tout module optionnel : Licence::allows(Module::X) (règle 15).
 * Enregistré en singleton ; la clé est vérifiée une fois par requête.
 */
final class Licence
{
    private ?LicencePayload $payload = null;

    private bool $resolved = false;

    public function __construct(
        private readonly LicenceVerifier $verifier,
        private readonly ?string $key,
        private readonly string $installationId,
        private readonly int $graceDays,
    ) {}

    public function payload(): ?LicencePayload
    {
        if (! $this->resolved) {
            $this->resolved = true;
            $this->payload = $this->load();
        }

        return $this->payload;
    }

    public function state(?CarbonImmutable $today = null): LicenceState
    {
        $payload = $this->payload();
        if ($payload === null) {
            return LicenceState::Invalid;
        }

        $today ??= CarbonImmutable::now('UTC')->startOfDay();

        if ($today->lessThanOrEqualTo($payload->expiresOn)) {
            return LicenceState::Active;
        }

        return $today->lessThanOrEqualTo($payload->expiresOn->addDays($this->graceDays))
            ? LicenceState::Grace
            : LicenceState::ReadOnly;
    }

    /**
     * Le cœur est toujours permis, même sans licence valide (lecture seule gérée ailleurs) :
     * on ne bloque jamais la caisse en pleine journée.
     */
    public function allows(Module $module): bool
    {
        if ($module->isCore()) {
            return true;
        }

        $payload = $this->payload();

        return $payload !== null
            && $this->state() !== LicenceState::Invalid
            && in_array($module, $payload->modules, true);
    }

    public function maxBranches(): int
    {
        return $this->payload()?->maxBranches ?? 1;
    }

    public function coversDomain(string $host): bool
    {
        $domain = $this->payload()?->domain;
        $host = strtolower($host);

        return $domain !== null && ($host === $domain || str_ends_with($host, '.'.$domain));
    }

    private function load(): ?LicencePayload
    {
        if ($this->key === null || $this->key === '') {
            return null;
        }

        try {
            $payload = $this->verifier->verify($this->key);
        } catch (InvalidLicence) {
            return null;
        }

        return hash_equals($payload->installationId, $this->installationId) ? $payload : null;
    }
}
