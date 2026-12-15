<?php

declare(strict_types=1);

return [
    'module' => 'Memberships',
    'entitlements' => [
        'pause_requested' => [
            'label' => 'Pause requested from the phone',
            'title' => 'Pause requested: :client',
            'body' => ':offer, :days days from :from: accept or decline on their profile.',
        ],
        'reminder_ends_soon' => [
            'label' => 'Membership ends in 7 days',
            'title' => 'Membership ends in 7 days: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'reminder_ends_tomorrow' => [
            'label' => 'Membership ends tomorrow',
            'title' => 'Membership ends tomorrow: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'reminder_ended' => [
            'label' => 'Ended 3 days ago, not renewed',
            'title' => 'Ended 3 days ago, not renewed: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'reminder_pause_ends' => [
            'label' => 'Back from pause in 3 days',
            'title' => 'Back from pause in 3 days: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'reminder_pass_low' => [
            'label' => 'Pass almost used',
            'title' => 'Pass almost used: :count client(s)',
            'body' => ':clients. See Follow-ups.',
        ],
        'days_gifted' => [
            'label' => 'Days given by the manager',
            'title' => 'Free days: :client',
            'body' => ':days d on :offer · :reason · by :by.',
        ],
        'gift_requested' => [
            'label' => 'Free days asked of management',
            'title' => 'Free days to decide: :client',
            'body' => ':days d on :offer · :reason · asked by :by. Give or refuse on the client page.',
        ],
        'gift_accepted' => [
            'label' => 'Free days given by management',
            'title' => 'Free days given: :client',
            'body' => 'Management gives :days d on :offer. You can tell the client.',
        ],
        'gift_refused' => [
            'label' => 'Free days refused by management',
            'title' => 'Free days refused: :client',
            'body' => 'Management does not give the :days d asked on :offer. Their note is in the client\'s history.',
        ],
        'access_blocked' => [
            'label' => 'Access blocked by the manager',
            'title' => 'Access blocked: :client',
            'body' => ':reason · by :by. The scan refuses entry until unblocked.',
        ],
        'blocked_at_desk' => [
            'label' => 'Blocked client at the desk',
            'title' => 'At the desk: :client (access blocked)',
            'body' => ':reason. :by is waiting for you at the desk. Unblock from their page if it is sorted.',
        ],
        'branch_closed' => [
            'label' => 'Exceptional closure',
            'title' => 'Gym closed :dates',
            'body' => ':reason · recorded by :by. :effect',
        ],
        'weekly_report' => [
            'label' => 'Monday review',
            'title' => 'Weekly review · :branch',
            'body' => 'Week :week: :summary',
        ],
        'transferred' => [
            'label' => 'Membership transferred',
            'title' => 'Membership transferred: :client',
            'body' => ':offer · :what · :origin · :reason · by :by.',
        ],
    ],
];
