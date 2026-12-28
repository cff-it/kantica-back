<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Compte administrateur originel
    |--------------------------------------------------------------------------
    |
    | Créé par `php artisan app:deploy` tant qu'aucun admin n'existe. Les variables
    | ne sont nécessaires qu'au premier déploiement : un compte existant n'est
    | jamais modifié (son mot de passe se change ensuite depuis l'application).
    |
    */

    'super_admin' => [
        'mail'     => env('SUPER_ADMIN_MAIL'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fuseau de la chorale
    |--------------------------------------------------------------------------
    |
    | Fuseau dans lequel se lisent « le jour de l'événement » (les présences se saisissent à partir de ce jour, KAN-12)
    | et l'heure saisie dans « Nouvel événement » quand elle n'a pas de décalage. `app.timezone` reste en UTC : les dates
    | déjà enregistrées sont en UTC, le changer les décalerait toutes.
    |
    */

    'timezone' => env('KANTICA_TIMEZONE', 'Indian/Antananarivo'),

    /*
    |--------------------------------------------------------------------------
    | Lectures du jour (KAN-109)
    |--------------------------------------------------------------------------
    |
    | API publique de l'AELF (sans clé) : lectures et nom du jour liturgique, par date et par calendrier (réglage de la
    | chorale, `afrique` par défaut). Appel côté serveur, avec un délai maximal ; chaque réponse est gardée en cache par date
    | et calendrier. `enabled` à faux coupe tout appel (les tests, ou l'AELF en panne durable) : les lectures sont alors
    | « indisponibles », la messe se crée quand même.
    |
    */

    'aelf' => [
        'enabled'     => (bool) env('KANTICA_AELF_ENABLED', true),
        'url'         => env('KANTICA_AELF_URL', 'https://api.aelf.org/v1'),
        'timeout'     => (int) env('KANTICA_AELF_TIMEOUT', 6),
        'cache_hours' => (int) env('KANTICA_AELF_CACHE_HOURS', 24),
    ],

    /*
    |--------------------------------------------------------------------------
    | Partitions des chants
    |--------------------------------------------------------------------------
    |
    | Disque des fichiers de partition (KAN-100, décision du cadrage) : `local` par défaut, dont la racine
    | (storage/app/private) est sur le volume durable de la préprod Railway (monté sur storage/app). Pour passer à S3 plus
    | tard, définir le disque `s3` (AWS_*) et KANTICA_SCORES_DISK=s3. Une partition s'ouvre par une adresse signée de
    | courte durée (minutes), sans jeton : un nouvel onglet n'envoie pas l'en-tête Authorization. L'adresse émise pour
    | l'admin, seule à ouvrir une partition masquée, vaut moins longtemps : elle ouvre le fichier à qui la détient.
    |
    */

    'scores' => [
        'disk'              => env('KANTICA_SCORES_DISK', 'local'),
        'url_minutes'       => (int) env('KANTICA_SCORES_URL_MINUTES', 120),
        'admin_url_minutes' => (int) env('KANTICA_SCORES_ADMIN_URL_MINUTES', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Images des diapositives
    |--------------------------------------------------------------------------
    |
    | Disque des images posées sur les diapositives d'une messe (KAN-127) : par défaut celui des partitions (`local` : sa
    | racine storage/app/private est sur le volume durable de la préprod Railway). KANTICA_SLIDE_IMAGES_DISK pour les ranger
    | ailleurs.
    |
    */

    'slide_images' => [
        'disk' => env('KANTICA_SLIDE_IMAGES_DISK', env('KANTICA_SCORES_DISK', 'local')),
    ],

    /*
    |--------------------------------------------------------------------------
    | PDF de la documentation
    |--------------------------------------------------------------------------
    |
    | Disque des PDF importés dans le menu « Documentation » : par défaut celui des partitions (`local` : sa racine
    | storage/app/private est sur le volume durable de la préprod Railway). Comme une partition, un PDF s'ouvre par une adresse
    | signée de courte durée ; celle d'un brouillon, émise pour qui gère la documentation, vaut moins longtemps.
    |
    */

    'documents' => [
        'disk'              => env('KANTICA_DOCUMENTS_DISK', env('KANTICA_SCORES_DISK', 'local')),
        'url_minutes'       => (int) env('KANTICA_DOCUMENTS_URL_MINUTES', 120),
        'draft_url_minutes' => (int) env('KANTICA_DOCUMENTS_DRAFT_URL_MINUTES', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | Début des classements
    |--------------------------------------------------------------------------
    |
    | Les classements (KAN-3, KAN-26) comptent à partir de ce jour, à minuit à l'heure de la chorale (« Présences depuis
    | janvier 2023 » sur la maquette). Renvoyé aux écrans dans `meta.since`, pour qu'ils n'aient pas à le recopier.
    |
    */

    'rankings_since' => '2023-01-01',

    /*
    |--------------------------------------------------------------------------
    | Adresse du front
    |--------------------------------------------------------------------------
    |
    | Les liens envoyés par mail qui s'ouvrent dans l'application, et non dans l'API, mènent ici : écran « Nouveau mot de
    | passe » du mot de passe oublié (KAN-85). Sans barre finale. Jamais déduite de la requête : un en-tête `Host` ou
    | `Origin` forgé ferait partir le lien, avec son jeton, vers un autre site. Par défaut, le serveur Vite du poste de
    | développement ; sur la préprod, l'adresse publique du front.
    |
    */

    'front_url' => rtrim((string) env('KANTICA_FRONT_URL', 'http://localhost:5173'), '/'),

];
