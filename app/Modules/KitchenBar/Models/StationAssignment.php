<?php

declare(strict_types=1);

namespace App\Modules\KitchenBar\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Attribution d'un membre du personnel à un poste de préparation (R97, R98).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $preparation_station_id
 * @property string $user_id
 * @property string|null $assigned_by
 * @property Carbon $created_at
 */
final class StationAssignment extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = ['id'];
}
