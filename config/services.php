<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // WhatsApp delivery of portal sign-in codes, until a Saudi SMS sender name is registered.
    'ultramsg' => [
        'url' => env('ULTRAMSG_URL', 'https://api.ultramsg.com'),
        'instance' => env('ULTRAMSG_INSTANCE'),
        'token' => env('ULTRAMSG_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Esri World Imagery Wayback: a parcel's satellite picture year by year.
    // With ESRI_API_KEY set every request carries it; without one the
    // archive's public endpoints are used.
    'esri' => [
        'api_key' => env('ESRI_API_KEY'),
        'wayback_config' => env('ESRI_WAYBACK_CONFIG', 'https://s3-us-west-2.amazonaws.com/config.maptiles.arcgis.com/waybackconfig.json'),
        'wayback_tiles' => env('ESRI_WAYBACK_TILES', 'https://wayback.maptiles.arcgis.com/arcgis/rest/services/World_Imagery/WMTS/1.0.0/default028mm/MapServer/tile'),
    ],

    'mapbox' => [
        'token' => env('MAPBOX_TOKEN', ''),
    ],

];
