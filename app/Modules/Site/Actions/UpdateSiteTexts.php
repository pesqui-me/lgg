<?php

declare(strict_types=1);

namespace App\Modules\Site\Actions;

use App\Modules\Site\Models\SiteContent;
use App\Modules\Site\Queries\SiteTexts;
use App\Support\I18n\TranslatableText;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre les textes du site saisis dans le Studio. Un texte vide reprend le texte par défaut.
 */
final readonly class UpdateSiteTexts
{
    /**
     * @param  array<string, array<string, string>>  $texts  clé => [langue => texte]
     */
    public function handle(array $texts): void
    {
        DB::transaction(function () use ($texts): void {
            foreach (SiteTexts::KEYS as $key) {
                if (! array_key_exists($key, $texts)) {
                    continue;
                }
                $content = TranslatableText::of($texts[$key]);
                if ($content->isEmpty()) {
                    SiteContent::query()->where('key', $key)->delete();

                    continue;
                }
                SiteContent::query()->updateOrCreate(['key' => $key], ['content' => $content]);
            }
        });
    }
}
