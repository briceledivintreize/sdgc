<?php

declare(strict_types=1);

namespace App\Support\Realtime;

/**
 * Noms des canaux privés (cahier §15.3 ; docs/09-operations-temps-reel.md R99).
 * Une seule définition, partagée par la diffusion et par l'autorisation.
 */
final class Channels
{
    public static function orders(string $establishmentId): string
    {
        return "establishment.{$establishmentId}.orders";
    }

    public static function station(string $establishmentId, string $stationId): string
    {
        return "establishment.{$establishmentId}.station.{$stationId}";
    }

    public static function tracking(string $orderId): string
    {
        return "tracking.{$orderId}";
    }
}
