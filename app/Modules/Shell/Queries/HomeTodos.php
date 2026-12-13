<?php

declare(strict_types=1);

namespace App\Modules\Shell\Queries;

use App\Support\Home\HomeRegistry;
use App\Support\Home\Todo;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

/**
 * Ce qui attend l'équipe aujourd'hui dans une succursale, tous modules confondus, limité à ce que
 * la personne connectée a le droit de faire.
 */
final readonly class HomeTodos
{
    public function __construct(private HomeRegistry $registry) {}

    /** @return list<Todo> */
    public function for(int $branchId): array
    {
        $todos = [];
        foreach ($this->registry->todoSources() as $source) {
            foreach ($source->todos($branchId) as $todo) {
                if ($todo->count > 0 && Route::has($todo->route) && ($todo->abilities === [] || Gate::any($todo->abilities))) {
                    $todos[] = $todo;
                }
            }
        }

        usort($todos, fn (Todo $a, Todo $b): int => [$a->order, $a->key] <=> [$b->order, $b->key]);

        return $todos;
    }
}
