<?php

declare(strict_types=1);

namespace App\Support\Events;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Journal des événements métier (cahier §12.4, §14.8 ; R82). À appeler DANS la
 * transaction de l'opération : l'événement et l'opération sont enregistrés ensemble.
 * « Ne pas synchroniser uniquement des états finaux » : chaque fait est conservé.
 */
final class EventJournal
{
    /** @param array<string, mixed> $payload */
    public function record(
        string $organizationId,
        string $establishmentId,
        string $aggregateType,
        string $aggregateId,
        string $eventType,
        array $payload,
        string $idempotencyKey,
    ): void {
        DB::table('sync_events')->insert([
            'id' => (string) Str::uuid7(),
            'organization_id' => $organizationId,
            'establishment_id' => $establishmentId,
            'origin_node_id' => (string) (config('platform.node.id') ?: '00000000-0000-0000-0000-000000000000'),
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'event_type' => $eventType,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'occurred_at' => now(),
            'sync_status' => 'local_only',
            'idempotency_key' => $idempotencyKey,
        ]);
    }
}
