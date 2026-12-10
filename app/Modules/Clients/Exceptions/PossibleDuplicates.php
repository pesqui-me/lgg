<?php

declare(strict_types=1);

namespace App\Modules\Clients\Exceptions;

use App\Modules\Clients\Models\Person;
use DomainException;
use Illuminate\Support\Collection;

/**
 * Des fiches existantes ressemblent beaucoup au client qu'on veut créer.
 */
final class PossibleDuplicates extends DomainException
{
    /**
     * @param  Collection<int, Person>  $matches
     */
    public function __construct(public readonly Collection $matches)
    {
        parent::__construct('possible_duplicates');
    }
}
