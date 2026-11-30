<?php

declare(strict_types=1);

/*
| Diffusion temps réel (cahier §15.3 ; docs/09-operations-temps-reel.md R99 à R102).
| Production : Reverb. Développement sans serveur WebSocket : « log ». Tests : « null »
| (les canaux sont alors vérifiés avec le pilote Reverb configuré par phpunit.xml).
*/
return [

    'default' => env('BROADCAST_CONNECTION', 'null'),

    'connections' => [

        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            // Adresse utilisée par l'application pour publier (réseau interne en production).
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
            ],
            // R101 : un serveur temps réel lent ou absent ne bloque pas les opérations métier.
            'client_options' => [
                'timeout' => 3,
                'connect_timeout' => 2,
            ],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
