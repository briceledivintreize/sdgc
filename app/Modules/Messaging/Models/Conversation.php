<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Models;

use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Conversation liée à une commande (cahier §8.3, §14.5 ; R157 à R163).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $order_id
 * @property string|null $customer_session_id
 * @property string $table_id
 * @property string $status open | closed
 * @property string|null $closed_by
 * @property Carbon|null $closed_at
 * @property Carbon|null $last_message_at
 * @property Carbon $created_at
 */
final class Conversation extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'closed_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    /** @return HasMany<Message, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->orderBy('created_at');
    }
}
