<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\PreRegistration;
use App\Modules\Clients\Support\PhotoImage;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pose le selfie d'une pré-inscription : carré de 400 px, réencodé, sur le disque privé. */
final readonly class ChangePreRegistrationPhoto
{
    public function handle(PreRegistration $pre, string $contents): PreRegistration
    {
        if ($pre->expires_at->isPast()) {
            throw ClientRefused::because('pre_registration_closed');
        }
        $jpeg = PhotoImage::square($contents, ChangeClientPhoto::SIZE, ChangeClientPhoto::QUALITY);
        $path = 'clients/pre/'.$pre->public_id.'/'.Str::random(40).'.jpg';
        $disk = Storage::disk(ChangeClientPhoto::DISK);
        $disk->put($path, $jpeg);

        $old = $pre->photo_path;
        $pre->forceFill(['photo_path' => $path])->save();
        if ($old !== null) {
            $disk->delete($old);
        }

        return $pre;
    }
}
