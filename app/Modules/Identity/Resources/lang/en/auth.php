<?php

declare(strict_types=1);

return [
    'login' => [
        'title' => 'Sign in',
        'email' => 'Email address',
        'password' => 'Password',
        'remember' => 'Stay signed in',
        'submit' => 'Sign in',
        'failed' => 'Wrong email or password.',
        'suspended' => 'This account is suspended. Contact your manager.',
        'throttled' => 'Too many attempts. Try again in :seconds seconds.',
    ],
    'invitation' => [
        'title' => 'Choose your password',
        'intro' => 'Welcome :name. Choose a password to activate your account.',
        'password' => 'New password',
        'password_confirmation' => 'Confirm password',
        'submit' => 'Activate my account',
        'invalid' => 'This link is no longer valid. Ask for a new invitation.',
        'mail_subject' => 'Your access to :app',
        'mail_body' => 'Hello :name, an account has been created for you on :app. Choose your password with this link, valid for 7 days:',
        'mail_button' => 'Choose my password',
    ],
    'branch' => [
        'label' => 'Branch',
        'all' => 'All branches',
    ],
];
