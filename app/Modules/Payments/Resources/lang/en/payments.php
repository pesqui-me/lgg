<?php

declare(strict_types=1);

return [
    'providers' => [
        'fedapay' => 'Mobile Money and bank card',
        'kkiapay' => 'Mobile Money, bank card and KkiaPay wallet',
    ],
    'status' => [
        'succeeded' => 'Paid',
        'pending' => 'Pending',
        'expired' => 'Not completed',
    ],
    'checkout' => [
        'title' => 'Payment',
        'choose' => 'How would you like to pay?',
        'pay_with' => 'Pay with',
        'redirecting' => 'Opening payment…',
        'paid' => 'Payment received, thank you!',
        'paid_hint' => 'Your payment via :provider is confirmed.',
        'continue' => 'Continue',
        'back' => 'Back',
        'expired' => 'This payment request has expired. Please start again from the website.',
        'not_confirmed' => 'Your payment is not confirmed yet. If you have paid, confirmation will arrive shortly; otherwise you can try again.',
        'unavailable' => 'Online payment is not available at the moment.',
    ],
    'settings' => [
        'nav_description' => 'Online payment methods offered to customers.',
        'nav' => 'Online payment',
        'title' => 'Online payment',
        'intro' => 'Turn on the payment methods offered to your customers on the website. If several are on, the customer chooses.',
        'providers' => 'Providers',
        'keys_ok' => 'Keys in place',
        'keys_missing' => 'Keys missing on the server',
        'sandbox' => 'Test mode',
        'live' => 'Live mode',
        'currency_unsupported' => ':currency not accepted',
        'webhook' => 'Notification URL to register with the provider',
        'keys_hint' => 'Each provider\'s keys are entered on the server (.env file), never in the application.',
        'save' => 'Save',
        'saved' => 'Settings saved.',
        'test' => 'Make a test payment',
        'test_description' => 'Test payment',
        'not_licensed' => 'Your licence does not include online payment yet. Contact the publisher to enable it.',
        'recent' => 'Latest payments',
        'none' => 'No payments yet.',
    ],
    'errors' => [
        'amount' => 'The amount must be positive.',
        'no_provider' => 'No online payment method is active.',
        'closed' => 'This payment request can no longer be paid.',
        'provider_unavailable' => ':provider is not available.',
        'gateway' => ':provider is not responding right now. Please try again shortly.',
    ],
];
