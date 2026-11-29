<?php

declare(strict_types=1);

namespace App\Modules\QrAccess\Models;

use App\Modules\QrAccess\States\QrKind;
use App\Support\Tenancy\BelongsToEstablishment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;

/**
 * Jeton QR d'une table (règles R32 à R36). Le secret n'est JAMAIS stocké en clair :
 * hash SHA-256 pour la recherche, version chiffrée (APP_KEY) pour retélécharger.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $establishment_id
 * @property string $table_id
 * @property QrKind $kind
 * @property string $public_token_hash
 * @property string $token_encrypted
 * @property int $token_version
 * @property string $status
 * @property string|null $generated_by
 * @property Carbon $generated_at
 * @property Carbon|null $printed_at
 * @property Carbon|null $revoked_at
 */
final class TableQrToken extends Model
{
    use BelongsToEstablishment;
    use HasUuids;

    protected $table = 'table_qr_tokens';

    protected $fillable = [
        'table_id', 'kind', 'public_token_hash', 'token_encrypted', 'token_version',
        'status', 'generated_by', 'generated_at', 'printed_at', 'revoked_at',
    ];

    protected $hidden = ['public_token_hash', 'token_encrypted'];

    protected function casts(): array
    {
        return [
            'kind' => QrKind::class,
            'token_version' => 'integer',
            'generated_at' => 'datetime',
            'printed_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function plainToken(): string
    {
        return Crypt::decryptString($this->token_encrypted);
    }
}
