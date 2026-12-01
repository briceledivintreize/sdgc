<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Paramètres propres à la plateforme
|--------------------------------------------------------------------------
| Voir docs/04-variables-et-services.md. Les paramètres métier de chaque
| établissement (§19) ne sont PAS ici : ils vivent en base, par établissement.
*/

return [

    // cloud | edge — même image applicative, rôle différent (docs/01-architecture.md §1.2)
    'node' => [
        'role' => env('APP_NODE_ROLE', 'cloud'),
        'id' => env('APP_NODE_ID'),
    ],

    // Préfixe encodé dans les QR imprimés : doit rester stable dans le temps.
    'qr_public_base_url' => env('QR_PUBLIC_BASE_URL', rtrim((string) env('APP_URL', 'http://localhost'), '/').'/q'),

    'customer_session_ttl_minutes' => (int) env('CUSTOMER_SESSION_TTL_MINUTES', 360),

    // Disque des images du catalogue (R63) : « local » ou un disque compatible S3.
    'media_disk' => env('MEDIA_DISK', 'local'),

    // Durée de validité d'une invitation (règle R12).
    'invitation_ttl_days' => (int) env('INVITATION_TTL_DAYS', 7),

    // Adresse du serveur temps réel vue par le NAVIGATEUR (R99). Elle peut différer de
    // l'adresse de publication (REVERB_HOST), par exemple derrière le proxy HTTPS.
    // Transmise à l'exécution (balise meta) : la même image sert partout (docs/01 §13).
    'realtime' => [
        'key' => env('REVERB_APP_KEY'),
        'host' => env('REVERB_PUBLIC_HOST', env('REVERB_HOST')),
        'port' => (int) env('REVERB_PUBLIC_PORT', env('REVERB_PORT', 443)),
        'scheme' => env('REVERB_PUBLIC_SCHEME', env('REVERB_SCHEME', 'https')),
    ],

    'idempotency_key_ttl_hours' => (int) env('IDEMPOTENCY_KEY_TTL_HOURS', 48),

    'rate_limits' => [
        'api_per_minute' => (int) env('RATE_LIMIT_API_PER_MINUTE', 120),
        // Inscription et parcours publics d'invitation, par adresse IP.
        'auth_per_minute' => (int) env('RATE_LIMIT_AUTH_PER_MINUTE', 10),
        'public_orders_per_minute' => (int) env('RATE_LIMIT_PUBLIC_ORDERS_PER_MINUTE', 10),
        'public_requests_per_minute' => (int) env('RATE_LIMIT_PUBLIC_REQUESTS_PER_MINUTE', 5),
        'service_requests_per_minute' => (int) env('RATE_LIMIT_SERVICE_REQUESTS_PER_MINUTE', 6),
        // docs/18 : dans un établissement, tous les téléphones du Wi-Fi sortent par la MÊME
        // adresse IP. Les limites visent donc chaque téléphone (sa session client) ; le
        // plafond par adresse, garde-fou contre l'abus, vaut cette limite × ce facteur.
        'shared_ip_factor' => max(1, (int) env('RATE_LIMIT_SHARED_IP_FACTOR', 10)),
    ],

    'defaults' => [
        'currency' => env('DEFAULT_CURRENCY', 'XAF'),
        'establishment_timezone' => env('DEFAULT_ESTABLISHMENT_TIMEZONE', 'Africa/Douala'),
    ],

];
