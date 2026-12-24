<?php

/*
 * Valeurs initiales des domaines, utilisées par DomaineSeeder
 */
return [
    'sis' => [
        'api_url' => env('APP_GESTSIS_API_URL', ''),
        'app_url' => env('APP_GESTSIS_APP_URL', ''),
        'mail_from' => env('MAIL_FROM_SIS', 'support@gestsis.ch'),
    ],
    'eca' => [
        'mail_from' => env('MAIL_FROM_ECA', 'support@gesteca.ch'),
    ],
];
