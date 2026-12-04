<?php

declare(strict_types=1);

namespace Backkeep\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of a backup's operation log: which step ran, and what happened.
 *
 * @property int $id
 * @property int $backup_id
 * @property string $step
 * @property string $level
 * @property string $message
 * @property array<string, mixed>|null $context
 * @property Carbon|null $created_at
 */
class BackupLog extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return (string) config('backkeep.tables.logs', 'backkeep_backup_logs');
    }

    /**
     * @return BelongsTo<Backup, $this>
     */
    public function backup(): BelongsTo
    {
        return $this->belongsTo(Backup::class, 'backup_id');
    }
}
