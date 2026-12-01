<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Actions;

use App\Modules\AuditSecurity\Contracts\AuditLogger;
use App\Modules\Establishments\Models\Establishment;
use App\Modules\IdentityAccess\Contracts\Authorizer;
use App\Modules\IdentityAccess\Contracts\Permission;
use App\Modules\IdentityAccess\Contracts\RoleAssignments;
use App\Modules\Tenancy\Contracts\Organizations;
use App\Support\Errors\BusinessRuleViolation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Crée un établissement (règles R5 à R7).
 *
 * - Sans organisation désignée et sans organisation où il peut créer : une
 *   organisation est créée et l'auteur en devient Propriétaire.
 * - Avec une seule organisation où il peut créer : on l'utilise.
 * - Avec plusieurs : l'organisation doit être précisée.
 */
final readonly class CreateEstablishment
{
    public function __construct(
        private Authorizer $authorizer,
        private Organizations $organizations,
        private RoleAssignments $roles,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input  champs validés par StoreEstablishmentRequest
     */
    public function __invoke(string $userId, array $input): Establishment
    {
        return DB::transaction(function () use ($userId, $input): Establishment {
            $organizationId = $this->resolveOrganization($userId, $input);
            $name = (string) $input['name'];

            $establishment = Establishment::query()->create([
                'organization_id' => $organizationId,
                'name' => $name,
                'slug' => self::uniqueSlug($name),
                'type' => $input['type'],
                'country' => isset($input['country']) && is_string($input['country']) ? strtoupper($input['country']) : null,
                'timezone' => $input['timezone'],
                'currency' => strtoupper((string) $input['currency']),
                'locale' => $input['locale'],
                'address' => $input['address'] ?? null,
                'phone' => $input['phone'] ?? null,
            ]);
            $establishment->refresh();

            $this->audit->record(
                'establishment.created', 'establishment', $establishment->id,
                $organizationId, $establishment->id, null, $establishment->auditSnapshot(), $userId,
            );

            return $establishment;
        });
    }

    /** @param array<string, mixed> $input */
    private function resolveOrganization(string $userId, array $input): string
    {
        $requested = $input['organization_id'] ?? null;

        if (is_string($requested)) {
            if (! $this->authorizer->canInOrganization($userId, Permission::EstablishmentsCreate, $requested)) {
                // 404 et non 403 : on ne révèle pas l'existence de l'organisation.
                throw new BusinessRuleViolation('organization_not_found', 'Organisation introuvable.', 404);
            }

            return $requested;
        }

        $candidates = $this->authorizer->organizationsWhere($userId, Permission::EstablishmentsCreate);

        if (count($candidates) > 1) {
            throw new BusinessRuleViolation(
                'organization_required',
                'Vous gérez plusieurs organisations : précisez dans laquelle créer l’établissement.',
                422,
            );
        }

        if (count($candidates) === 1) {
            return $candidates[0];
        }

        $name = is_string($input['organization_name'] ?? null) && $input['organization_name'] !== ''
            ? $input['organization_name']
            : (string) $input['name'];

        $organization = $this->organizations->create($name, $userId);
        $this->roles->grantOwner($userId, $organization->id);

        return $organization->id;
    }

    private static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 60, '') ?: 'etablissement';

        return Establishment::query()->where('slug', $base)->exists()
            ? $base.'-'.Str::lower(Str::random(5))
            : $base;
    }
}
