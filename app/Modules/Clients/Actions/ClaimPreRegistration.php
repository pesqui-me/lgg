<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Enums\ConsentKind;
use App\Modules\Clients\Enums\ConsentSource;
use App\Modules\Clients\Models\Person;
use App\Modules\Clients\Models\PreRegistration;
use Illuminate\Support\Facades\Storage;

/**
 * La pré-inscription devient une fiche à l'accueil : le selfie passe sur la fiche si l'accueil
 * n'a pas pris d'autre photo, l'accord pour les offres WhatsApp suit, puis la pré-inscription
 * est effacée.
 */
final readonly class ClaimPreRegistration
{
    public function __construct(
        private ChangeClientPhoto $photos,
        private RecordClientConsent $consents,
    ) {}

    /**
     * @param  bool  $takePhoto  false quand l'accueil a écarté le selfie
     */
    public function handle(PreRegistration $pre, Person $person, bool $takePhoto = true): Person
    {
        $disk = Storage::disk(ChangeClientPhoto::DISK);
        if ($takePhoto && $person->photo_path === null && $pre->photo_path !== null && $disk->exists($pre->photo_path)) {
            $this->photos->handle($person, (string) $disk->get($pre->photo_path));
        }
        if ($pre->whatsapp_offers) {
            // Daté du jour où le client a coché la case sur son téléphone.
            $this->consents->handle($person, ConsentKind::OffersWhatsApp, true, ConsentSource::PreRegistration, null, $pre->created_at);
        }
        if ($pre->photo_path !== null) {
            $disk->delete($pre->photo_path);
        }
        $pre->delete();

        return $person;
    }
}
