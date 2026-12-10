<?php

declare(strict_types=1);

use App\Support\I18n\TranslatableText;

it('affiche la langue demandée, puis la langue principale, puis la première renseignée', function (): void {
    config(['app.locale' => 'fr', 'app.fallback_locale' => 'en']);
    $text = TranslatableText::of(['en' => ' Monthly ', 'fr' => 'Mensuel', 'de' => '  ', 'x' => 3]);

    expect($text->values)->toBe(['en' => 'Monthly', 'fr' => 'Mensuel'])
        ->and($text->in('en'))->toBe('Monthly')
        ->and($text->in('zh'))->toBe('Mensuel')
        ->and(TranslatableText::of(['es' => 'Mensual'])->in('zh'))->toBe('Mensual')
        ->and(TranslatableText::of([])->in('fr'))->toBe('')
        ->and(TranslatableText::of([])->isEmpty())->toBeTrue()
        ->and(json_encode($text))->toBe('{"en":"Monthly","fr":"Mensuel"}');
});
