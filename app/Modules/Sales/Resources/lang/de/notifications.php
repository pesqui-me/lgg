<?php

declare(strict_types=1);

return [
    'module' => 'Verkäufe',
    'sales' => [
        'sale_refunded' => [
            'label' => 'Verkauf erstattet',
            'title' => 'Verkauf :reference erstattet',
            'body' => ':amount erstattet. Grund: :reason',
        ],
        'sale_cancelled' => [
            'label' => 'Verkauf innerhalb von 15 Minuten storniert',
            'title' => 'Verkauf :reference storniert',
            'body' => ':amount zurückgegeben. Grund: :reason',
        ],
        'tab_limit_reached' => [
            'label' => 'Rechnung: Grenze erreicht',
            'title' => 'Rechnungsgrenze von :client',
            'body' => 'Der Empfang konnte :amount nicht hinzufügen: Die Rechnung steht bei :due von :limit.',
        ],
        'cash_float_differs' => [
            'label' => 'Kasse: anderes Wechselgeld bei Öffnung',
            'title' => ':staff hat mit :float geöffnet',
            'body' => 'Beim letzten Abschluss blieben :proposed in der Schublade.',
        ],
        'cash_gap' => [
            'label' => 'Kasse: Differenz beim Abschluss',
            'title' => 'Differenz von :gap in der Kasse von :staff',
            'body' => 'Erklärung: :reason.',
        ],
        'cash_gap_large' => [
            'label' => 'Kasse: große Differenz (Leitung)',
            'title' => 'Große Kassendifferenz: :gap',
            'body' => 'Kasse von :staff. Erklärung: :reason.',
        ],
        'cash_left_open' => [
            'label' => 'Kasse abends noch offen',
            'title' => 'Die Kasse von :staff ist nicht geschlossen',
            'body' => 'Geöffnet :since. Nichts schließt von selbst: Sie wird durch Zählen der Schublade geschlossen.',
        ],
        'cash_out_large' => [
            'label' => 'Kasse: große Entnahme (Code der Filialleitung)',
            'title' => ':amount aus der Kasse von :staff entnommen',
            'body' => ':category · :reason. Genehmigt von :approver.',
        ],
        'discount_granted' => [
            'label' => 'Rabatt mit dem Code der Filialleitung',
            'title' => ':percent % Rabatt auf :reference',
            'body' => ':discount, genehmigt von :approver. Grund: :reason',
        ],
        'credit_note_issued' => [
            'label' => 'Gutschrift zu einer Rechnung',
            'title' => 'Gutschrift :reference zur Rechnung :invoice',
            'body' => ':customer · :amount. Grund: :reason',
        ],
        'tab_reminded' => [
            'label' => 'Anschreiben: Erinnerung an den Kunden gesendet',
            'title' => 'Erinnerung an :client gesendet',
            'body' => 'Das Anschreiben steht bei :due, seit :days Tagen offen.',
        ],
    ],
];
