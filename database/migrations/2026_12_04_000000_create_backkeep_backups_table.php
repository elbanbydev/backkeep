<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = (string) config('backkeep.tables.backups', 'backkeep_backups');

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
            $blueprint->string('name')->unique();
            $blueprint->string('type', 20)->index();
            $blueprint->string('status', 20)->index();
            $blueprint->string('environment', 50)->nullable()->index();
            $blueprint->string('destination', 50)->nullable();
            $blueprint->string('path')->nullable();
            $blueprint->json('locations')->nullable();
            $blueprint->unsignedBigInteger('size')->nullable();
            $blueprint->unsignedInteger('duration_ms')->nullable();
            $blueprint->text('error')->nullable();
            $blueprint->timestamp('started_at')->nullable();
            $blueprint->timestamp('finished_at')->nullable();
            $blueprint->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists((string) config('backkeep.tables.backups', 'backkeep_backups'));
    }
};
