<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Contracts\MemberStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property MemberStatus $status
 */
final class OrganizationMember extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'user_id', 'status'];

    protected function casts(): array
    {
        return ['status' => MemberStatus::class];
    }
}
