<?php

declare(strict_types=1);

namespace App\Support\Realtime;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Événement temps réel générique (cahier §15.3 ; R100) : nom, canaux privés et contenu
 * minimal. Toujours déclenché par Realtime::afterCommit().
 */
final class RealtimeEvent implements ShouldBroadcastNow
{
    /**
     * @param  list<string>  $channels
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
