<?php

declare(strict_types=1);

namespace App\Modules\Establishments\Http\Resources;

use App\Modules\Establishments\Models\Establishment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Establishment */
final class EstablishmentResource extends JsonResource
{
    /** @var list<string>|null */
    private ?array $permissions = null;

    /** @param list<string> $permissions */
    public function withPermissions(array $permissions): self
    {
        $this->permissions = $permissions;

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'type' => $this->type->value,
            'address' => $this->address,
            'country' => $this->country,
            'timezone' => $this->timezone,
            'currency' => $this->currency,
            'locale' => $this->locale,
            'phone' => $this->phone,
            'status' => $this->status,
            'order_acceptance_status' => $this->order_acceptance_status->value,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'my_permissions' => $this->when($this->permissions !== null, fn (): ?array => $this->permissions),
        ];
    }
}
