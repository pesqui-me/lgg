<?php

declare(strict_types=1);

use App\Support\Spreadsheet\CellDate;
use App\Support\Spreadsheet\CellText;

it('lit les dates comme on les tape dans un tableur', function (string $raw, string|false|null $expected, ?int $pivot = null): void {
    $date = CellDate::parse($raw, $pivot);

    expect($date === false || $date === null ? $date : $date->toDateString())->toBe($expected);
})->with([
    'vide' => ['', null],
    'jour puis mois' => ['04/03/2026', '2026-03-04'],
    'mois puis jour, quand le mois dépasse 12' => ['03/24/2026', '2026-03-24'],
    'points (allemand)' => ['24.12.2026', '2026-12-24'],
    'ISO' => ['2026-12-24', '2026-12-24'],
    'ISO avec heure' => ['2026-12-24 08:30:00', '2026-12-24'],
    'collée' => ['20261224', '2026-12-24'],
    'nombre de jours Excel' => ['46380', '2026-12-24'],
    'en toutes lettres' => ['4 mars 2026', '2026-03-04'],
    'premier du mois' => ['1er décembre 2026', '2026-12-01'],
    'en anglais' => ['March 4, 2026', '2026-03-04'],
    'abrégée' => ['4-mar-26', '2026-03-04'],
    'année courte : un abonnement' => ['15/01/27', '2027-01-15'],
    'année courte : une naissance' => ['15/01/95', '1995-01-15', 26],
    'jour impossible' => ['31/02/2026', false],
    'une année seule' => ['1995', false],
    'du texte' => ['bientôt', false],
]);

it('simplifie un texte pour le comparer', function (): void {
    expect(CellText::simplify('  Modèle d\'abonnement '))->toBe('modele d abonnement')
        ->and(CellText::simplify('HOUÉNOU Fafa (MJ)'))->toBe('houenou fafa')
        ->and(CellText::simplify('Carnet 10 séances'))->toBe('carnet 10 seances');
});
