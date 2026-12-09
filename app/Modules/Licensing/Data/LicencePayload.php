<?php

declare(strict_types=1);

namespace App\Modules\Licensing\Data;

use App\Modules\Licensing\Enums\Module;
use App\Modules\Licensing\Exceptions\InvalidLicence;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;

/**
 * Contenu signé d'une clé de licence.
 */
final readonly class LicencePayload
{
    /**
     * @param  list<Module>  $modules
     */
    public function __construct(
        public string $installationId,
        public string $domain,
        public array $modules,
        public int $maxBranches,
        public CarbonImmutable $expiresOn,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $installation = $data['installation_id'] ?? null;
        $domain = $data['domain'] ?? null;
        $modules = $data['modules'] ?? null;
        $maxBranches = $data['max_branches'] ?? null;
        $expires = $data['expires_on'] ?? null;

        if (! is_string($installation) || ! is_string($domain) || ! is_array($modules)
            || ! is_int($maxBranches) || ! is_string($expires)) {
            throw InvalidLicence::malformed();
        }

        $parsed = [];
        foreach ($modules as $module) {
            $case = is_string($module) ? Module::tryFrom($module) : null;
            if ($case !== null) {
                $parsed[] = $case;
            }
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $expires, 'UTC');
        } catch (InvalidFormatException) {
            $date = null;
        }

        if ($date === null) {
            throw InvalidLicence::malformed();
        }

        return new self($installation, strtolower($domain), $parsed, $maxBranches, $date);
    }

    /**
     * @return array{installation_id: string, domain: string, modules: list<string>, max_branches: int, expires_on: string}
     */
    public function toArray(): array
    {
        return [
            'installation_id' => $this->installationId,
            'domain' => $this->domain,
            'modules' => array_map(fn (Module $m): string => $m->value, $this->modules),
            'max_branches' => $this->maxBranches,
            'expires_on' => $this->expiresOn->format('Y-m-d'),
        ];
    }
}
