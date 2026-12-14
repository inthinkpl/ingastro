<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dane sprzedawcy (wystawcy faktur subskrypcyjnych SaaS)
    |--------------------------------------------------------------------------
    */
    'seller' => [
        'name'         => env('INVOICE_SELLER_NAME', config('app.name', 'InGastro SaaS')),
        'nip'          => preg_replace('/\D+/', '', (string) env('INVOICE_SELLER_NIP', '1234567890')),
        'address'      => env('INVOICE_SELLER_ADDRESS', 'ul. Innowacyjna 10'),
        'postal_code'  => env('INVOICE_SELLER_POSTAL_CODE', '00-001'),
        'city'         => env('INVOICE_SELLER_CITY', 'Warszawa'),
        'country_code' => env('INVOICE_SELLER_COUNTRY', 'PL'),
        'bank_account' => preg_replace('/\s+/', '', (string) env('INVOICE_SELLER_BANK_ACCOUNT', '')),
        'email'        => env('INVOICE_SELLER_EMAIL', env('MAIL_FROM_ADDRESS', 'faktury@ingastro.pl')),
    ],

    /*
    |--------------------------------------------------------------------------
    | Konfiguracja Krajowego Systemu e-Faktur (KSeF)
    |--------------------------------------------------------------------------
    */
    'enabled'   => filter_var(env('KSEF_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'env'       => env('KSEF_ENV', 'test'), // test | demo | prod
    'token'     => env('KSEF_TOKEN', ''),
    'auto_send' => filter_var(env('KSEF_AUTO_SEND', false), FILTER_VALIDATE_BOOLEAN),

    'endpoints' => [
        'test' => 'https://ksef-test.mf.gov.pl/api',
        'demo' => 'https://ksef-demo.mf.gov.pl/api',
        'prod' => 'https://ksef.mf.gov.pl/api',
    ],

    /*
    |--------------------------------------------------------------------------
    | Parametry schematu e-Faktury FA(3)
    |--------------------------------------------------------------------------
    */
    'schema' => [
        'form_code'      => 'FA',
        'schema_version' => '1-0E',
        'variant'        => '3',
        'namespace'      => 'http://crd.gov.pl/wzor/2025/06/25/13775/',
        'vat_rate'       => 23,
        'pkwiu'          => '62.01.11.0',
    ],
];