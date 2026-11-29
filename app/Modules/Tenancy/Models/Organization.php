<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string $owner_user_id
 * @property string $status
 */
final class Organization extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'slug', 'owner_user_id', 'status'];
}
