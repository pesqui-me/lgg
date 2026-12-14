<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Data\ClientInput;
use App\Modules\Clients\Data\PreRegistrationInput;
use App\Modules\Clients\Enums\ClientSource;
use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\PreRegistration;
use App\Modules\Organization\Contracts\Branches;
use App\Modules\Organization\Contracts\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Enregistre la pré-inscription faite par le client sur son téléphone. Elle attend l'accueil
 * 7 jours. Le même numéro dans le même club reprend la même pré-inscription (et le même code)
 * au lieu d'en créer une autre.
 */
final readonly class PreRegisterClient
{
    public const int DAYS = 7;

    public function __construct(
        private NormalizeClient $normalize,
        private Settings $settings,
        private Branches $branches,
        private PurgePreRegistrations $purge,
    ) {}

    public function handle(PreRegistrationInput $input): PreRegistration
    {
        if (! $this->branches->exists($input->branchId) || $this->settings->get('clients.pre_registration', $input->branchId) !== true) {
            throw ClientRefused::because('pre_registration_closed');
        }
        if (trim($input->phone) === '') {
            throw ClientRefused::because('phone_required');
        }
        $data = $this->normalize->handle(new ClientInput(
            $input->firstName,
            $input->lastName,
            $input->phone,
            birthDate: $input->birthDate,
            source: ClientSource::Poster,
        ));
        if ($data['phone_key'] === null) {
            throw ClientRefused::because('phone_required');
        }

        $this->purge->handle();

        $values = [
            'first_name' => self::tidy(mb_substr((string) $data['first_name'], 0, 80)),
            'last_name' => self::tidy(mb_substr((string) $data['last_name'], 0, 80)),
            'phone' => $data['phone'],
            'phone_key' => $data['phone_key'],
            'birth_date' => $data['birth_date'],
            'whatsapp_offers' => $input->whatsappOffers,
            'expires_at' => CarbonImmutable::now()->addDays(self::DAYS),
        ];

        $existing = PreRegistration::query()->withoutGlobalScopes()
            ->where('branch_id', $input->branchId)
            ->where('phone_key', $data['phone_key'])
            ->valid()
            ->first();
        if ($existing !== null) {
            $existing->fill($values)->save();

            return $existing;
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return PreRegistration::query()->create($values + ['branch_id' => $input->branchId, 'code' => self::newCode()]);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Sur un téléphone, on tape souvent tout en minuscules : « awa » devient « Awa ». Un nom écrit
     * avec des majuscules (« DOSSOU », « de la Fontaine ») est gardé tel quel.
     */
    private static function tidy(string $name): string
    {
        return mb_strtolower($name) === $name ? mb_convert_case($name, MB_CASE_TITLE) : $name;
    }

    private static function newCode(): string
    {
        $alphabet = PreRegistration::ALPHABET;
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }
}
