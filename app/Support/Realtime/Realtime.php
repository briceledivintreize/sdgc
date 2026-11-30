<?php

declare(strict_types=1);

namespace App\Support\Realtime;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Diffusion temps réel (docs/09-operations-temps-reel.md R100 à R102).
 *
 * - La diffusion part APRÈS la validation de la transaction : une écriture annulée
 *   n'est jamais annoncée.
 * - Un serveur temps réel injoignable ne fait pas échouer l'opération métier déjà
 *   validée : l'incident est journalisé, et les écrans se resynchronisent par l'API
 *   (« l'écran fait foi, pas la notification », cahier §8.1).
 */
final class Realtime
{
    public static function afterCommit(object $event): void
    {
        DB::afterCommit(static function () use ($event): void {
            try {
                event($event);
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Paramètres publics transmis au navigateur (clé et adresse du serveur), ou null
     * si le temps réel n'est pas configuré : les écrans l'annoncent et s'actualisent
     * périodiquement.
     *
     * @return array{key: string, host: string, port: int, scheme: string}|null
     */
    public static function clientConfig(): ?array
    {
        $key = config('platform.realtime.key');
        $host = config('platform.realtime.host');

        if (config('broadcasting.default') !== 'reverb' || ! is_string($key) || $key === '' || ! is_string($host) || $host === '') {
            return null;
        }

        $scheme = config('platform.realtime.scheme');

        return [
            'key' => $key,
            'host' => $host,
            'port' => (int) config('platform.realtime.port'),
            'scheme' => $scheme === 'http' ? 'http' : 'https',
        ];
    }
}
