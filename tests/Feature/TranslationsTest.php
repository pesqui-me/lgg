<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

it('a les mêmes clés de traduction dans les 5 langues', function (string $pattern): void {
    /** @var list<string> $locales */
    $locales = config('app.supported_locales');
    $keys = [];
    $reference = null;

    foreach ($locales as $locale) {
        $keys[$locale] = [];
        foreach (glob(str_replace('{locale}', $locale, $pattern)) ?: [] as $file) {
            $keys[$locale][basename($file, '.php')] = array_keys(Arr::dot(require $file));
        }
        ksort($keys[$locale]);
        $reference ??= $keys[$locale];

        expect($keys[$locale])->toBe($reference, "Clés différentes pour « {$locale} » ({$pattern})");
    }
})->with(function (): array {
    $root = dirname(__DIR__, 2);
    $patterns = ['commun' => $root.'/lang/{locale}/*.php'];
    foreach (glob($root.'/app/Modules/*/Resources/lang', GLOB_ONLYDIR) ?: [] as $dir) {
        $patterns[basename(dirname($dir, 2))] = $dir.'/{locale}/*.php';
    }

    return $patterns;
});
