<?php

declare(strict_types=1);

namespace App\Modules\Shell\Queries;

use App\Modules\Organization\Contracts\Branches;
use App\Modules\Shell\Data\FigureView;
use App\Modules\Shell\Enums\Period;
use App\Support\Home\Todo;
use App\Support\I18n\Translate;
use Carbon\CarbonImmutable;

/**
 * Le point du jour d'un club, prêt à coller dans WhatsApp : les chiffres comparés au jour
 * habituel, puis ce qui reste à faire.
 */
final readonly class DayPoint
{
    public function __construct(
        private HomeFigures $figures,
        private HomeTodos $todos,
        private Branches $branches,
    ) {}

    public function text(int $branchId): string
    {
        $locale = app()->getLocale();
        $timezone = $this->branches->timezone($branchId) ?? (string) config('app.timezone');
        $now = CarbonImmutable::now($timezone)->settings(['locale' => $locale]);
        $branch = $this->branches->names([$branchId])[$branchId] ?? '';

        $lines = [
            '*'.Translate::text('shell::shell.home.point.heading', ['branch' => $branch]).'*',
            Translate::text('shell::shell.home.point.when', [
                'date' => $now->isoFormat('dddd D MMMM'),
                'time' => $now->format('H').($locale === 'fr' ? ' h ' : ':').$now->format('i'),
            ]),
            '',
        ];

        foreach ($this->figures->for([$branchId], Period::Day) as $figure) {
            $lines[] = '• '.$this->figureLine($figure);
        }

        $todos = $this->todos->for($branchId);
        if ($todos !== []) {
            $lines[] = '';
            $lines[] = Translate::text('shell::shell.home.point.todo');
            foreach ($todos as $todo) {
                $lines[] = '• '.self::todoLine($todo);
            }
        }

        return implode("\n", $lines);
    }

    private function figureLine(FigureView $figure): string
    {
        $line = Translate::text('shell::shell.home.point.line', ['label' => $figure->label, 'value' => $figure->value]);
        if ($figure->usualText !== null) {
            $line .= ' ('.Translate::text('shell::shell.home.point.usual', ['value' => $figure->usualText]).')';
        }

        return $line;
    }

    private static function todoLine(Todo $todo): string
    {
        return trans_choice($todo->label, $todo->count, ['count' => $todo->count]);
    }
}
