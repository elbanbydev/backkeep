<?php

declare(strict_types=1);

namespace Hifz\Models;

use Hifz\Enums\BackupStatus;
use Hifz\Enums\BackupType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One backup run and everything known about it.
 *
 * @property int $id
 * @property string $name
 * @property BackupType $type
 * @property BackupStatus $status
 * @property string|null $environment
 * @property string|null $destination
 * @property string|null $path
 * @property array<string, string>|null $locations
 * @property array<string, array{size:int, mtime:int, sha256:string}>|null $manifest
 * @property int|null $base_backup_id
 * @property int|null $size
 * @property int|null $duration_ms
 * @property string|null $error
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Backup extends Model
{
    protected $guarded = [];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'type' => BackupType::class,
        'status' => BackupStatus::class,
        'locations' => 'array',
        'manifest' => 'array',
        'size' => 'integer',
        'duration_ms' => 'integer',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return (string) config('hifz.tables.backups', 'hifz_backups');
    }

    /**
     * @return HasMany<BackupLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(BackupLog::class, 'backup_id')->orderBy('id');
    }

    public function isCompleted(): bool
    {
        return $this->status === BackupStatus::Completed;
    }

    public function fileName(): string
    {
        return $this->path === null ? $this->name : basename($this->path);
    }

    public function humanSize(): string
    {
        $bytes = (float) ($this->size ?? 0);
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $index = 0;

        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }

        return $index === 0
            ? sprintf('%d %s', (int) $bytes, $units[$index])
            : sprintf('%.2f %s', $bytes, $units[$index]);
    }

    public function humanDuration(): string
    {
        if ($this->duration_ms === null) {
            return 'not recorded';
        }

        $seconds = $this->duration_ms / 1000;

        return $seconds < 60
            ? sprintf('%.1fs', $seconds)
            : sprintf('%dm %02ds', (int) floor($seconds / 60), (int) $seconds % 60);
    }

    /**
     * @param  Builder<Backup>  $query
     * @return Builder<Backup>
     */
    public function scopeOfType(Builder $query, BackupType|string $type): Builder
    {
        return $query->where('type', $type instanceof BackupType ? $type->value : $type);
    }

    /**
     * @param  Builder<Backup>  $query
     * @return Builder<Backup>
     */
    public function scopeOfStatus(Builder $query, BackupStatus|string $status): Builder
    {
        return $query->where('status', $status instanceof BackupStatus ? $status->value : $status);
    }

    /**
     * @param  Builder<Backup>  $query
     * @return Builder<Backup>
     */
    public function scopeOfEnvironment(Builder $query, string $environment): Builder
    {
        return $query->where('environment', $environment);
    }

    /**
     * The name a browser should see when downloading this file.
     */
    public function downloadName(): string
    {
        return $this->fileName();
    }
}
