<?php

declare(strict_types=1);

arch('fichiers en types stricts')
    ->expect('App')
    ->toUseStrictTypes();

arch('aucune fonction de débogage')
    ->expect(['dd', 'dump', 'ddd', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

// Les règles sur les Actions (finales, handle(), sans façade) arrivent avec le premier module métier.

arch('Support ne dépend d\'aucun module')
    ->expect('App\Support')
    ->not->toUse('App\Modules');
