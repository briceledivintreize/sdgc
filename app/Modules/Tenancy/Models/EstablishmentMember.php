<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Modules\Tenancy\Contracts\MemberStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Adhésion à un établissement. Pas de scope tenant automatique : ces lignes sont
 * précisément ce qui sert à établir l'accès, avant que le contexte existe. Elles
 * sont toujours lues par (establishment_id, user_id) explicites.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $user_id
 * @property MemberStatus $status
 * @property Carbon $created_at
 */
final class EstablishmentMember extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'establishment_id', 'user_id', 'status'];

    protected function casts(): array
    {
        return ['status' => MemberStatus::class];
    }
}
