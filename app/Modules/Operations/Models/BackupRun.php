<?php

declare(strict_types=1);

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Exécution d'une sauvegarde ou d'une restauration de contrôle (R176). Table de plateforme.
 *
 * @property string $id
 * @property string $kind backup | verify
 * @property string $status running | succeeded | failed
 * @property string|null $backup_id
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property int|null $size_bytes
 * @property array<string, mixed>|null $details
 * @property string|null $error
 */
final class BackupRun extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'size_bytes' => 'integer',
            'details' => 'array',
        ];
    }

    public static function lastSucceeded(string $kind): ?self
    {
        return self::query()->where('kind', $kind)->where('status', 'succeeded')->orderByDesc('started_at')->first();
    }
}
