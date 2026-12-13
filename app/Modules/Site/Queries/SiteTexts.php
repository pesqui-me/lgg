<?php

declare(strict_types=1);

namespace App\Modules\Site\Queries;

use App\Modules\Site\Models\SiteContent;
use App\Support\I18n\TranslatableText;
use App\Support\I18n\Translate;

/**
 * Textes du site : ceux du Studio s'ils sont remplis, sinon un texte par défaut traduit.
 */
final class SiteTexts
{
    /** Textes modifiables dans le Studio. */
    public const array KEYS = ['hero_title', 'hero_subtitle', 'about', 'login_quote'];

    /** @var array<string, TranslatableText>|null */
    private ?array $loaded = null;

    public function get(string $key, ?string $locale = null): string
    {
        $text = $this->stored($key)?->in($locale) ?? '';

        return $text !== '' ? $text : Translate::text('site::site.defaults.'.$key, [], $locale);
    }

    public function stored(string $key): ?TranslatableText
    {
        $this->loaded ??= SiteContent::query()->get()->mapWithKeys(fn (SiteContent $c): array => [$c->key => $c->content])->all();

        return $this->loaded[$key] ?? null;
    }
}
