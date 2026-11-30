<?php

declare(strict_types=1);

namespace App\Modules\Ordering\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Signalement d'un article manquant ou d'une erreur (cahier §7.5 ; R117, R118).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $order_id
 * @property string|null $order_item_id
 * @property string $kind missing | wrong | other
 * @property string|null $note
 * @property string $status open | resolved
 * @property string|null $reported_by
 * @property string|null $resolved_by
 * @property string|null $resolution_note
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 */
final class OrderIssue extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    public const KINDS = ['missing', 'wrong', 'other'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
