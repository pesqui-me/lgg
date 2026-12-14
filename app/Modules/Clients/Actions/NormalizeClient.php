<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Support\Phone;
use App\Modules\Organization\Contracts\Settings;

/**
 * Nettoie une saisie de fiche client et la transforme en colonnes. Un numéro saisi sans
 * indicatif reçoit celui de l'organisation (réglage clients.phone_prefix).
 */
final readonly class NormalizeClient
{
    public function __construct(private Settings $settings) {}

    /**
     * @return array<string, mixed>
     */
    public function handle(ClientInput $input): array
    {
        $first = $this->clean($input->firstName);
        $last = $this->clean($input->lastName);
        if ($first === '' || $last === '') {
            throw ClientRefused::because('name_required');
        }
        $prefix = $this->prefix();
        $phone = Phone::withPrefix($input->phone, $prefix);
        $email = $input->email !== null && trim($input->email) !== '' ? mb_strtolower(trim($input->email)) : null;
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ClientRefused::because('email_invalid');
        }
        if ($phone === null && $email === null) {
            throw ClientRefused::because('contact_required');
        }
        $emergencyName = $this->clean((string) $input->emergencyName);

        return [
            'first_name' => $first,
            'last_name' => $last,
            'phone' => $phone,
            'phone_key' => Phone::key($phone),
            'email' => $email,
            'birth_date' => $input->birthDate?->toDateString(),
            'gender' => $input->gender?->value,
            'home_branch_id' => $input->homeBranchId,
            'notes' => $input->notes !== null && trim($input->notes) !== '' ? trim($input->notes) : null,
            'emergency_name' => $emergencyName === '' ? null : mb_substr($emergencyName, 0, 120),
            'emergency_phone' => Phone::withPrefix($input->emergencyPhone, $prefix),
            'referrer_id' => $input->referrerId,
            'source' => $input->source?->value,
        ];
    }

    public function prefix(): string
    {
        return trim((string) $this->settings->get('clients.phone_prefix'));
    }

    private function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
