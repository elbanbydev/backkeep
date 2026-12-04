<?php

declare(strict_types=1);

namespace Hifz\Data;

final class BackupStats
{
    public function __construct(
        public readonly int $total,
        public readonly int $completed,
        public readonly int $failed,
        public readonly int $totalSize,
        public readonly int $averageSize,
        public readonly int $averageDurationMs,
    ) {
    }

    /**
     * @return array{total:int, completed:int, failed:int, total_size:int, average_size:int, average_duration_ms:int}
     */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'completed' => $this->completed,
            'failed' => $this->failed,
            'total_size' => $this->totalSize,
            'average_size' => $this->averageSize,
            'average_duration_ms' => $this->averageDurationMs,
        ];
    }
}
