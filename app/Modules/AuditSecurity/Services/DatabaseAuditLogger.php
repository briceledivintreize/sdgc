<?php

declare(strict_types=1);

namespace App\Modules\AuditSecurity\Services;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\AuditSecurity\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;

final readonly class DatabaseAuditLogger implements AuditLogger
{
    /** Clés jamais conservées dans les instantanés (cahier §14.9). */
    private const SENSITIVE_KEYS = ['password', 'password_confirmation', 'remember_token', 'token', 'token_hash', 'secret'];

    public function __construct(
        private Request $request,
        private TenantContext $context,
    ) {}

    public function record(
        string $action,
        string $entityType,
        ?string $entityId,
        string $organizationId,
        ?string $establishmentId,
        ?array $before = null,
        ?array $after = null,
        ?string $actorUserId = null,
    ): void {
        $actor = $actorUserId ?? $this->request->user()?->getAuthIdentifier();

        // L'écriture vise explicitement l'établissement concerné, qui peut être créé
        // dans cette même requête (avant que le contexte tenant n'existe).
        $this->context->withoutScope(fn () => AuditLog::query()->create([
            'organization_id' => $organizationId,
            'establishment_id' => $establishmentId,
            'actor_user_id' => is_string($actor) ? $actor : null,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before_snapshot' => $before === null ? null : self::sanitize($before),
            'after_snapshot' => $after === null ? null : self::sanitize($after),
            'ip_address' => $this->request->ip(),
            'user_agent' => self::truncate($this->request->userAgent()),
        ]));
    }

    /**
     * @param  array<array-key, mixed>  $snapshot
     * @return array<array-key, mixed>
     */
    private static function sanitize(array $snapshot): array
    {
        $clean = [];

        foreach ($snapshot as $key => $value) {
            if (in_array(strtolower((string) $key), self::SENSITIVE_KEYS, true)) {
                continue;
            }

            $clean[$key] = is_array($value) ? self::sanitize($value) : $value;
        }

        return $clean;
    }

    private static function truncate(?string $value): ?string
    {
        return $value === null ? null : mb_substr($value, 0, 500);
    }
}
