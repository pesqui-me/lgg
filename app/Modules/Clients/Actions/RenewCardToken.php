<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Person;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * « Nouveau lien » : la carte sur téléphone du client change d'adresse quand le lien est perdu ou
 * a été partagé. L'ancien lien ne mène plus nulle part, ni ceux des doublons fusionnés dans cette
 * fiche. Le QR code d'une carte déjà imprimée ne marche plus non plus ; son code-barres, oui.
 */
final readonly class RenewCardToken
{
    public function handle(Person $person, ?int $by = null): string
    {
        if ($person->merged_into_id !== null) {
            throw ClientRefused::because('merged');
        }
        if ($person->trashed()) {
            throw ClientRefused::because('card_unavailable');
        }

        return DB::transaction(function () use ($person, $by): string {
            // Les fiches fusionnées ici (et celles fusionnées dans celles-ci) gardaient leur lien.
            $absorbed = [];
            $level = [$person->id];
            for ($depth = 0; $depth < 5 && $level !== []; $depth++) {
                $level = array_map('intval', Person::withTrashed()->whereIn('merged_into_id', $level)->pluck('id')->all());
                $absorbed = [...$absorbed, ...$level];
            }
            if ($absorbed !== []) {
                Person::withTrashed()->whereIn('id', $absorbed)->update(['card_token' => null]);
            }

            for ($attempt = 1; ; $attempt++) {
                $token = IssueCardToken::generate();
                try {
                    Person::withTrashed()->whereKey($person->id)->update([
                        'card_token' => $token,
                        'card_renewed_at' => CarbonImmutable::now(),
                        'card_renewed_by' => $by,
                    ]);
                } catch (UniqueConstraintViolationException $e) {
                    if ($attempt >= 3) {
                        throw $e;
                    }

                    continue;
                }
                $person->refresh();

                return $token;
            }
        });
    }
}
