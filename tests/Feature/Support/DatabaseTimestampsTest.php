<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

// MariaDB 10.6 (production et CI) ajoute ON UPDATE CURRENT_TIMESTAMP à la première colonne timestamp
// sans défaut explicite : une date (entrée, expiration, encaissement) changerait à chaque modification.
it('ne laisse aucune colonne de date se mettre à jour toute seule', function (): void {
    if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
        $this->markTestSkipped('Propre à MariaDB et MySQL.');
    }

    $columns = DB::select("SELECT TABLE_NAME AS t, COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND LOWER(EXTRA) LIKE '%on update%'");

    expect(array_map(fn (object $column): string => $column->t.'.'.$column->c, $columns))->toBe([]);
});
