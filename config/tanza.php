<?php

return [
    'prototype_notice' => env('TANZA_PROTOTYPE_NOTICE', true),
    'sample_content' => env('TANZA_SAMPLE_CONTENT', true),
    'privacy_version' => '2026-12-draft',

    'documents' => [
        'disk' => env('TANZA_DOCUMENT_DISK', 'local'),
        'max_kb' => 10240,
        'mimes' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
        'retention_days' => env('TANZA_DOCUMENT_RETENTION_DAYS'),
    ],

    'payments' => [
        'driver' => env('TANZA_PAYMENT_DRIVER', 'fake'),
        'fake_secret' => env('TANZA_FAKE_WEBHOOK_SECRET'),
        'due_days' => 10,
    ],
    'sms' => ['driver' => env('TANZA_SMS_DRIVER', 'log')],
    'scanner' => ['driver' => env('TANZA_SCANNER_DRIVER', 'basic')],

    // The office whose staff may verify residents.
    'verifying_office' => 'Tanza ID Office',

    // Fixed-date national holidays (month-day). Add movable and local ones as Y-m-d.
    'holidays' => ['01-01', '04-09', '05-01', '06-12', '11-01', '11-30', '12-08', '12-25', '12-30', '12-31'],

    'topics' => ['Permits', 'Education', 'Health', 'Community', 'Advisory'],
];
