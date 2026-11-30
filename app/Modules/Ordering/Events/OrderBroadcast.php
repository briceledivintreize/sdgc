<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Événement temps réel d'une commande (cahier §15.3 ; R100). Le contenu est minimal :
 * identifiant, statut et version. Les écrans rechargent l'état par l'API.
 *
 * Diffusion immédiate (sans file) : la réception doit prendre quelques secondes au
 * plus (§18). Elle est déclenchée par App\Support\Realtime\Realtime::afterCommit().
 */
final class OrderBroadcast implements ShouldBroadcastNow
{
    /**
     * @param  string  $name  nom de l'événement (§15.3), ex. « OrderSubmitted »
     * @param  list<string>  $channels  canaux privés (App\Support\Realtime\Channels)
     * @param  array<string, scalar|null>  $payload
     */
    public function __construct(
        public readonly string $name,
        public readonly array $channels,
        public readonly array $payload,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (string $channel): PrivateChannel => new PrivateChannel($channel), $this->channels);
    }

    public function broadcastAs(): string
    {
        return $this->name;
    }

    /** @return array<string, scalar|null> */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
