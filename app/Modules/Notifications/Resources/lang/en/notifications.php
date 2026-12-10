<?php

declare(strict_types=1);

return [
    'channels' => [
        'in_app' => 'In the app',
        'mail' => 'Email',
        'push' => 'Push notification',
        'whatsapp' => 'WhatsApp',
        'sms' => 'SMS',
    ],
    'importance' => [
        'info' => 'Information',
        'action' => 'To do',
        'urgent' => 'Urgent',
    ],
    'timing' => [
        'immediate' => 'Immediately',
        'grouped' => 'Grouped',
        'daily_digest' => 'Evening summary',
    ],
    'digest' => [
        'subject' => 'Summary: :count notification(s)',
        'heading' => 'Your summary',
    ],
    'errors' => [
        'unknown_rule' => 'The rule ":code" does not exist.',
        'mandatory' => 'The rule ":code" is mandatory and cannot be turned off.',
        'fields' => 'The rule ":code" cannot be changed this way: :fields.',
    ],
    'bell' => [
        'label' => '{0} Notifications|{1} Notifications: 1 unread|[2,*] Notifications: :count unread',
    ],
    'inbox' => [
        'title' => 'Notifications',
        'mark_all' => 'Mark all as read',
        'mark_read' => 'Mark as read',
        'see_all' => 'See all notifications',
        'tab_all' => 'All',
        'tab_todo' => 'To do (:count)',
        'open_action' => 'To do',
        'empty' => 'No notifications yet.',
        'empty_todo' => 'Nothing to do. You are all caught up.',
    ],
    'preferences' => [
        'title' => 'My notifications',
        'intro' => 'Choose what you receive and through which channel.',
        'rules_title' => 'What I receive',
        'mandatory' => 'Mandatory: always sent.',
        'muted' => 'Muted: you no longer receive it.',
        'mute' => 'Mute',
        'unmute' => 'Unmute',
        'empty' => 'No notifications concern you yet.',
        'quiet_title' => 'Quiet hours',
        'quiet_intro' => 'During this time, only urgent notifications disturb you. The others arrive when it ends.',
        'quiet_enabled' => 'Turn on quiet hours',
        'quiet_start' => 'Start',
        'quiet_end' => 'End',
        'save' => 'Save',
        'saved' => 'Saved.',
        'link' => 'Settings',
    ],
];
