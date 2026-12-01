<?php

declare(strict_types=1);

namespace App\Modules\Operations\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Exécution de la tâche de conservation des données (docs/15 R189). Table de plateforme.
 *
 * @property string $id
 * @property string $status running | succeeded | failed
 * @property bool $dry_run
 * @property Carbon $started_at
 * @property Carbon|null $finished_at
 * @property array<string, int>|null $counts
 * @property string|null $error
 */
final class RetentionRun extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'dry_run' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'counts' => 'array',
        ];
    }

    /** Dernière exécution réelle réussie (les simulations ne comptent pas). */
    public static function lastSucceeded(): ?self
    {
        return self::query()->where('status', 'succeeded')->where('dry_run', false)->orderByDesc('started_at')->first();
    }
}
