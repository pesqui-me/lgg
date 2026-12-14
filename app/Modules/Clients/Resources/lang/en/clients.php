<?php

declare(strict_types=1);

return [
    'nav' => 'Clients',
    'list' => [
        'title' => 'Clients',
        'intro' => 'One record per client, valid in every branch.',
        'new' => 'New client',
        'search' => 'Search',
        'search_hint' => 'Code, name, phone or email',
        'show_archived' => 'Show archived records',
        'empty' => 'No clients yet.',
        'no_match' => 'No client matches this search.',
    ],
    'form' => [
        'new' => 'New client',
        'identity' => 'Identity and contact',
        'create' => 'Create record',
        'save' => 'Save',
        'created' => 'Record created. Client code: :code',
        'saved' => 'Record saved.',
        'since' => 'Client since :date',
        'contact_hint' => 'A phone number or an email is required to find and reach the client.',
        'archive' => 'Archive record',
        'archive_confirm' => 'Archive this record? It stays viewable and can be restored.',
        'archived' => 'Record archived.',
        'archived_badge' => 'Archived',
        'restore' => 'Restore record',
    ],
    'fields' => [
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'phone' => 'Phone',
        'email' => 'Email',
        'birth_date' => 'Date of birth',
        'gender' => 'Gender',
        'not_said' => 'Not specified',
        'home_branch' => 'Home branch',
        'notes' => 'Internal notes',
    ],
    'genders' => [
        'f' => 'Female',
        'm' => 'Male',
        'x' => 'Other',
    ],
    'duplicates' => [
        'title' => 'This client may already exist. Check these records before creating a new one:',
        'create_anyway' => 'Not the same person, create anyway',
    ],
    'merge' => [
        'title' => 'Merge a duplicate',
        'intro' => 'If this client has a second record, enter its code: its missing details are copied here, then it is archived. Code :code is kept.',
        'code' => 'Code of the duplicate record',
        'action' => 'Merge',
        'confirm' => 'Merge this duplicate into this record? This cannot be undone.',
        'done' => 'Record :code merged into this one.',
    ],
    'errors' => [
        'name_required' => 'First and last name are required.',
        'email_invalid' => 'This email address is not valid.',
        'contact_required' => 'Enter at least a phone number or an email.',
        'unknown_branch' => 'This branch does not exist.',
        'merged' => 'This record was merged into another one.',
        'merge_same' => 'A record cannot be merged with itself.',
        'merge_archived' => 'Both records must be active to be merged.',
        'not_found' => 'No active record with this code.',
    ],
    'home' => [
        'figure_new' => 'New clients',
    ],
    'command' => [
        'group' => 'Clients',
        'new' => 'New client',
        'new_named' => 'New client “:term”',
        'keywords' => 'client, member, sign up, register, add, create',
    ],
];
