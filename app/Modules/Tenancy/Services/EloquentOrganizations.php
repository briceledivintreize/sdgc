<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Services;

use App\Modules\Tenancy\Contracts\Memberships;
use App\Modules\Tenancy\Contracts\Organizations;
use App\Modules\Tenancy\Data\OrganizationData;
use App\Modules\Tenancy\Models\Organization;
use Illuminate\Support\Str;

final readonly class EloquentOrganizations implements Organizations
{
    public function __construct(private Memberships $memberships) {}

    public function find(string $organizationId): ?OrganizationData
    {
        $organization = Organization::query()->find($organizationId);

        return $organization === null ? null : self::toData($organization);
    }

    public function create(string $name, string $ownerUserId): OrganizationData
    {
        $organization = Organization::query()->create([
            'name' => $name,
            'slug' => self::uniqueSlug($name),
            'owner_user_id' => $ownerUserId,
            'status' => 'active',
        ]);

        $this->memberships->ensureOrganizationMember($organization->id, $ownerUserId);

        return self::toData($organization);
    }

    public function findMany(array $organizationIds): array
    {
        $result = [];

        foreach (Organization::query()->whereIn('id', $organizationIds)->get() as $organization) {
            $result[$organization->id] = self::toData($organization);
        }

        return $result;
    }

    private static function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name), 60, '') ?: 'organisation';

        return Organization::query()->where('slug', $base)->exists()
            ? $base.'-'.Str::lower(Str::random(5))
            : $base;
    }

    private static function toData(Organization $organization): OrganizationData
    {
        return new OrganizationData(
            $organization->id,
            $organization->name,
            $organization->slug,
            $organization->owner_user_id,
            $organization->status,
        );
    }
}
