<?php

declare(strict_types=1);

namespace App\Modules\IdentityAccess\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * Compte du personnel (cahier §14.1 ; règles R1 à R4).
 *
 * @property string $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string $status
 * @property string $locale
 * @property Carbon|null $last_login_at
 */
final class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasUuids;
    use Notifiable;

    protected $fillable = ['name', 'email', 'phone', 'password', 'status', 'locale', 'email_verified_at', 'last_login_at'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = [
        'status' => 'active',
        'locale' => 'fr',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function matchesIdentifier(?string $email, ?string $phone): bool
    {
        return ($email !== null && $this->email === $email) || ($phone !== null && $this->phone === $phone);
    }

    protected static function newFactory(): UserFactory
    {
        return UserFactory::new();
    }
}
