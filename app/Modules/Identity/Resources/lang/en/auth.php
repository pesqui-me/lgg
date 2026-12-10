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
    'forgot' => [
        'link' => 'Forgot your password?',
        'title' => 'Forgot password',
        'intro' => 'Enter your email address: you will receive a link to choose a new password.',
        'submit' => 'Send the link',
        'sent' => 'If an account exists with this address, a link has just been sent. Check your spam folder too.',
        'back' => 'Back to sign in',
    ],
    'reset' => [
        'title' => 'New password',
        'intro' => 'Hello :name. Choose your new password.',
        'submit' => 'Save the password',
        'mail_subject' => 'New password for :app',
        'mail_body' => 'Hello :name, you asked to change your password on :app. Choose it with this link, valid for 7 days. If you did not ask for this, ignore this email.',
        'mail_button' => 'Choose a new password',
    ],
];
