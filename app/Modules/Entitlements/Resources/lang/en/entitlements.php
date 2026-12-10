<?php

declare(strict_types=1);

return [
    'panel' => [
        'title' => 'Access rights',
        'none' => 'No access right for this client.',
        'all_branches' => 'All branches',
        'period' => 'from :from to :to',
        'from' => 'from :from',
        'sessions' => '{1} :count session|[2,*] :count sessions',
        'paused_days' => '{1} :count paused day|[2,*] :count paused days',
        'pause_period' => 'Paused from :from to :to',
        'cancelled' => 'Cancelled: :reason',
    ],
    'status' => [
        'scheduled' => 'Upcoming',
        'active' => 'Active',
        'paused' => 'Paused',
        'expired' => 'Expired',
        'cancelled' => 'Cancelled',
    ],
    'actions' => [
        'pause' => 'Pause',
        'resume' => 'Resume now',
        'cancel' => 'Cancel right',
        'confirm_pause' => 'Confirm pause',
        'confirm_cancel' => 'Confirm cancellation',
        'close' => 'Close',
    ],
    'pause' => [
        'start' => 'Pause start',
        'days' => 'Number of days',
        'left' => '{0} No pause days left|{1} :count day left|[2,*] :count days left',
        'reason' => 'Reason (optional)',
    ],
    'cancel' => [
        'reason' => 'Cancellation reason',
        'hint' => 'Required. It stays in the client\'s history.',
    ],
    'grant' => [
        'branch' => 'Branch',
        'offer' => 'Offer',
        'starts_on' => 'Start',
        'action' => 'Add right',
        'hint' => 'A future start date creates a pre-sale: the right becomes active on that day. Payment will be handled by the Sales module.',
    ],
    'errors' => [
        'unknown_client' => 'This client does not exist.',
        'offer_not_sold' => 'This offer is not sold at this branch.',
        'pause_not_allowed' => 'This right cannot be paused.',
        'pause_in_past' => 'A pause cannot start in the past.',
        'pause_too_short' => 'A pause lasts at least :min days.',
        'pause_quota' => ':left pause days left for this right.',
        'pause_overlap' => 'This pause overlaps another pause.',
        'no_pause' => 'No current or upcoming pause.',
        'already_cancelled' => 'This right is already cancelled.',
        'reason_required' => 'Enter a reason of at least 5 characters.',
    ],
];
