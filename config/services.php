<?php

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
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Connexion par Google et par Facebook (KAN-2)
    |--------------------------------------------------------------------------
    |
    | Clés du client OAuth « Application Web » de Google Cloud et de l'application Meta for Developers (App ID et App
    | Secret). Un fournisseur n'est proposé que si ses deux clés sont définies : sans elles, ses boutons sont masqués et
    | ses routes répondent 404. Les secrets ne quittent jamais le back. L'adresse de retour déclarée chez chaque
    | fournisseur est `{KANTICA_FRONT_URL}/auth/google/callback` ou `/auth/facebook/callback`.
    |
    | `graph_version` : version de l'API Graph de Meta (chaque version est retirée environ deux ans après sa sortie).
    | `pkce` : envoyer PKCE à Facebook, qui ne le documente que pour sa variante OpenID Connect ; Google le reçoit toujours.
    |
    */

    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    'facebook' => [
        'client_id'     => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'graph_version' => env('FACEBOOK_GRAPH_VERSION', 'v27.0'),
        'pkce'          => (bool) env('FACEBOOK_PKCE', false),
    ],

];
