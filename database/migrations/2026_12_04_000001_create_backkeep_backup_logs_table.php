<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $logs = (string) config('backkeep.tables.logs', 'backkeep_backup_logs');
        $backups = (string) config('backkeep.tables.backups', 'backkeep_backups');

        Schema::create($logs, function (Blueprint $blueprint) use ($backups): void {
            $blueprint->id();
            $blueprint->foreignId('backup_id')->constrained($backups)->cascadeOnDelete();
            $blueprint->string('step', 50)->index();
            $blueprint->string('level', 20)->default('info');
            $blueprint->text('message');
            $blueprint->json('context')->nullable();
            $blueprint->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists((string) config('backkeep.tables.logs', 'backkeep_backup_logs'));
    }
};
