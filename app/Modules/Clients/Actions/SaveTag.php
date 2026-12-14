<?php

declare(strict_types=1);

namespace App\Modules\Clients\Actions;

use App\Modules\Clients\Exceptions\ClientRefused;
use App\Modules\Clients\Models\Tag;
use App\Support\I18n\TranslatableText;

/** Crée ou renomme une étiquette (nom dans la langue de l'écran, unique parmi celles en usage). */
final readonly class SaveTag
{
    public function handle(string $name, ?Tag $tag = null): Tag
    {
        $name = trim((string) preg_replace('/\s+/u', ' ', $name));
        if ($name === '' || mb_strlen($name) > 40) {
            throw ClientRefused::because('tag_name_required');
        }
        $taken = Tag::query()->active()
            ->when($tag?->id, fn ($q, int $id) => $q->whereKeyNot($id))
            ->get()
            ->contains(fn (Tag $other): bool => mb_strtolower($other->name->in()) === mb_strtolower($name));
        if ($taken) {
            throw ClientRefused::because('tag_exists');
        }

        $tag ??= new Tag;
        $tag->fill(['name' => TranslatableText::of([...($tag->exists ? $tag->name->values : []), app()->getLocale() => $name])])->save();

        return $tag;
    }
}
