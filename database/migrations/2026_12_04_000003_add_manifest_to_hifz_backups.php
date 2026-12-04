<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = (string) config('hifz.tables.backups', 'hifz_backups');

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->json('manifest')->nullable()->after('checksum');
            $blueprint->unsignedBigInteger('base_backup_id')->nullable()->after('manifest');
        });
    }

    public function down(): void
    {
        $table = (string) config('hifz.tables.backups', 'hifz_backups');

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->dropColumn(['manifest', 'base_backup_id']);
        });
    }
};
