<?php

declare(strict_types=1);

namespace App\Modules\Access\Support;

use App\Modules\Access\Queries\LetIns;
use App\Support\Home\Todo;
use App\Support\Home\TodoSource;

/**
 * « À faire aujourd'hui » : les clients laissés entrer qui n'ont toujours pas régularisé.
 */
final readonly class AccessTodos implements TodoSource
{
    public function __construct(private LetIns $letIns) {}

    public function todos(int $branchId): array
    {
        $count = count($this->letIns->pending($branchId));

        return $count === 0 ? [] : [new Todo(
            'access.let_in_pending',
            'access::access.let_in.todo',
            $count,
            'access.index',
            ['tab' => 'log', 'filter' => 'let_in'],
            'user-check',
            20,
            ['access.view'],
        )];
    }
}
