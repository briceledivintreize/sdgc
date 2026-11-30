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

    /** Salle : plan, commandes à servir, demandes des clients (docs/10 R126). */
    public static function floor(string $establishmentId): string
    {
        return "establishment.{$establishmentId}.floor";
    }

    /** Notifications personnelles (R125) : seul le destinataire écoute. */
    public static function user(string $userId): string
    {
        return "user.{$userId}";
    }

    /** Demandes d'un client (R122), autorisé par son cookie de session client. */
    public static function customerSession(string $customerSessionId): string
    {
        return "customer-session.{$customerSessionId}";
    }

    public static function tracking(string $orderId): string
    {
        return "tracking.{$orderId}";
    }
}
