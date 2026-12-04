<?php

declare(strict_types=1);

namespace Backkeep\Health;

/**
 * What a monitoring check found, in a shape a command can print and an
 * endpoint can return.
 */
final class HealthReport
{
    /**
     * @param  list<array{label:string, ok:bool, detail:string}>  $items
     */
    public function __construct(
        public readonly array $items,
        public readonly ?\DateTimeInterface $lastBackupAt = null,
        public readonly ?int $hoursSinceLastBackup = null,
    ) {}

    public function ok(): bool
    {
        foreach ($this->items as $item) {
            if ($item['ok'] === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{ok:bool, last_backup_at:string|null, hours_since_last_backup:int|null, items:list<array{label:string, ok:bool, detail:string}>}
     */
    public function toArray(): array
    {
        return [
            'ok' => $this->ok(),
            'last_backup_at' => $this->lastBackupAt?->format(DATE_ATOM),
            'hours_since_last_backup' => $this->hoursSinceLastBackup,
            'items' => $this->items,
        ];
    }
}
