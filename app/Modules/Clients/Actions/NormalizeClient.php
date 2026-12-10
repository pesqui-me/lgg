<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Support\Phone;

/**
 * Nettoie une saisie de fiche client et la transforme en colonnes.
 */
final readonly class NormalizeClient
{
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
        $phone = Phone::clean($input->phone);
        $email = $input->email !== null && trim($input->email) !== '' ? mb_strtolower(trim($input->email)) : null;
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ClientRefused::because('email_invalid');
        }
        if ($phone === null && $email === null) {
            throw ClientRefused::because('contact_required');
        }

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
        ];
    }

    private function clean(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
