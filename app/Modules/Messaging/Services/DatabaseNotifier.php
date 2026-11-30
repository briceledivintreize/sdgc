<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Services;

use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\RoleAssignments;
use App\Modules\Messaging\Contracts\Notifier;
use App\Support\Realtime\Channels;
use App\Support\Realtime\Realtime;
use App\Support\Realtime\RealtimeEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final readonly class DatabaseNotifier implements Notifier
{
    public function __construct(
        private RoleAssignments $roles,
        private Authorizer $authorizer,
    ) {}

    public function notifyUsers(string $organizationId, string $establishmentId, array $userIds, string $type, array $payload): void
    {
        DB::afterCommit(function () use ($organizationId, $establishmentId, $userIds, $type, $payload): void {
            $candidates = $this->roles->staffCandidates($organizationId, $establishmentId);
            $recipients = array_values(array_intersect(array_unique($userIds), $candidates));

            $this->store($organizationId, $establishmentId, $recipients, $type, $payload);
        });
    }

    public function notifyHolders(
        string $organizationId,
        string $establishmentId,
        Permission $permission,
        string $type,
        array $payload,
        array $alsoUserIds = [],
    ): void {
        DB::afterCommit(function () use ($organizationId, $establishmentId, $permission, $type, $payload, $alsoUserIds): void {
            $activeIds = $this->roles->staffCandidates($organizationId, $establishmentId);

            $recipients = array_values(array_filter(
                $activeIds,
                fn (string $id): bool => $this->authorizer->can($id, $permission, $establishmentId),
            ));

            foreach ($alsoUserIds as $id) {
                if (in_array($id, $activeIds, true) && ! in_array($id, $recipients, true)) {
                    $recipients[] = $id;
                }
            }

            $this->store($organizationId, $establishmentId, $recipients, $type, $payload);
        });
    }

    /**
     * Après validation de l'opération : un échec ici ne l'annule pas. Il est journalisé,
     * et les écrans restent la source de vérité (§8.1).
     *
     * @param  list<string>  $recipients
     * @param  array<string, scalar|null>  $payload
     */
    private function store(string $organizationId, string $establishmentId, array $recipients, string $type, array $payload): void
    {
        if ($recipients === []) {
            return;
        }

        try {
            $now = now();
            $rows = [];

            foreach ($recipients as $userId) {
                $rows[] = [
                    'id' => (string) Str::uuid7(),
                    'organization_id' => $organizationId,
                    'establishment_id' => $establishmentId,
                    'recipient_user_id' => $userId,
                    'type' => $type,
                    'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                    'created_at' => $now,
                ];
            }

            DB::table('notifications')->insert($rows);
        } catch (Throwable $e) {
            report($e);

            return;
        }

        foreach ($recipients as $userId) {
            Realtime::afterCommit(new RealtimeEvent('NotificationCreated', [Channels::user($userId)], [
                'type' => $type,
                'establishment_id' => $establishmentId,
            ]));
        }
    }
}
