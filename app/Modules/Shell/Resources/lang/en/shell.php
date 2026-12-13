<?php

declare(strict_types=1);

return [
    'nav' => [
        'home' => 'Home',
        'settings' => 'Settings',
    ],
    'menu' => [
        'open' => 'Open the menu',
        'close' => 'Close the menu',
    ],
    'header' => [
        'all_branches' => 'All branches',
        'datetime' => 'dddd, MMMM D · h:mm A',
    ],
    'user' => [
        'logout' => 'Log out',
    ],
    'settings' => [
        'title' => 'Settings',
        'intro' => 'Company settings. Each person only sees what they are allowed to change; the rest of the team has no access.',
    ],
    'home' => [
        'all_branches' => 'All branches',
        'morning' => 'Good morning :name',
        'evening' => 'Good evening :name',
        'new_sale' => 'New sale',
        'new_client' => 'New client',
        'search_label' => 'Find a client',
        'search_placeholder' => 'Find a client: name, phone or code',
        'search_submit' => 'Search',
        'todo' => [
            'title' => 'To do today',
            'none' => 'Nothing waiting: everything is up to date.',
        ],
        'day' => [
            'title' => 'Today at :branch',
            'subtitle' => 'Compared with a usual :weekday, at the same time',
            'no_history' => 'Today. The comparison comes after a few weeks of activity.',
            'usual' => 'usual :value',
            'now' => 'today',
        ],
        'point' => [
            'title' => 'Daily summary',
            'subtitle' => 'Ready to paste into WhatsApp.',
            'heading' => 'Daily summary · :branch',
            'when' => ':date, :time',
            'todo' => 'To do:',
            'usual' => 'usual: :value',
            'line' => ':label: :value',
            'copy' => 'Copy',
            'copied' => 'Copied',
            'share' => 'WhatsApp',
        ],
        'branches' => [
            'title' => 'Your clubs',
            'period' => 'Period',
            'all' => 'All branches',
            'periods' => ['jour' => 'Today', 'semaine' => 'Week', 'mois' => 'Month'],
            'versus' => ['jour' => 'Compared with a usual same day, at the same time.', 'semaine' => 'Compared with last week, at the same point.', 'mois' => 'Compared with last month, at the same point.'],
            'todos' => '{1} :count to do|[2,*] :count to do',
            'open' => 'Open :branch',
        ],
    ],
];
