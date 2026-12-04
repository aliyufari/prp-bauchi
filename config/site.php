<?php

/**
 * Public website details. Anything left empty is simply not shown on the Contact page.
 */
return [
    'contact' => [
        'address' => env('SITE_ADDRESS', ''),
        'phone' => env('SITE_PHONE', ''),
        'email' => env('SITE_EMAIL', ''),
        'whatsapp' => env('SITE_WHATSAPP', ''),
        'hours' => env('SITE_HOURS', ''),
    ],
];
