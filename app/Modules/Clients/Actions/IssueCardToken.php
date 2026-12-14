<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Donne à une fiche le jeton de sa carte sur téléphone (/carte/{jeton}), s'il n'en a pas encore.
 * Le jeton est aussi dans le QR code du verso : il ne change pas d'une impression à l'autre.
 */
final readonly class IssueCardToken
{
    /** 26 caractères sur 32 possibles (130 bits), sans 0/o ni 1/l, en minuscules : insensible à la casse. */
    public const string ALPHABET = 'abcdefghijkmnpqrstuvwxyz23456789';

    public const int LENGTH = 26;

    public function handle(Person $person): string
    {
        if ($person->merged_into_id !== null) {
            throw ClientRefused::because('merged');
        }
        if ($person->card_token !== null) {
            return $person->card_token;
        }

        for ($attempt = 1; ; $attempt++) {
            $token = self::generate();
            try {
                $updated = Person::withTrashed()->whereKey($person->id)->whereNull('card_token')->update(['card_token' => $token]);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 3) {
                    throw $e;
                }

                continue;
            }
            // Deux postes au même instant : on garde le jeton déjà posé.
            $person->card_token = $updated === 1 ? $token : (string) Person::withTrashed()->whereKey($person->id)->value('card_token');

            return $person->card_token;
        }
    }

    public static function generate(): string
    {
        $token = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            $token .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $token;
    }
}
