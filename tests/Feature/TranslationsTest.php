<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

it('a les mêmes clés de traduction dans les 5 langues', function (): void {
    /** @var list<string> $locales */
    $locales = config('app.supported_locales');
    $reference = null;

    foreach ($locales as $locale) {
        foreach (glob(lang_path($locale.'/*.php')) ?: [] as $file) {
            $keys[$locale][basename($file, '.php')] = array_keys(Arr::dot(require $file));
        }
        ksort($keys[$locale]);
        $reference ??= $keys[$locale];

        expect($keys[$locale])->toBe($reference, "Clés différentes pour « {$locale} »");
    }
});
