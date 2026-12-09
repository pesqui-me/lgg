<?php

declare(strict_types=1);
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

arch('fichiers en types stricts')
    ->expect('App')
    ->toUseStrictTypes();

arch('aucune fonction de débogage')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('Support ne dépend d\'aucun module')
    ->expect('App\Support')
    ->not->toUse('App\Modules');

/**
 * @return list<string>
 */
function moduleNamespaces(string $folder): array
{
    return array_map(
        fn (string $dir): string => 'App\\Modules\\'.basename(dirname($dir)).'\\'.$folder,
        glob(dirname(__DIR__, 2).'/app/Modules/*/'.$folder, GLOB_ONLYDIR) ?: [],
    );
}

arch('les Actions sont finales et exposent handle()')
    ->expect(moduleNamespaces('Actions'))
    ->toBeFinal()
    ->toHaveMethod('handle');

arch('les événements de domaine sont émis après commit')
    ->expect(moduleNamespaces('Events'))
    ->toImplement(ShouldDispatchAfterCommit::class);
