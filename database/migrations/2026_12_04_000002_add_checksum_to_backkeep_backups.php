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

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->string('checksum', 64)->nullable()->after('size');
        });
    }

    public function down(): void
    {
        $table = (string) config('backkeep.tables.backups', 'backkeep_backups');

        Schema::table($table, function (Blueprint $blueprint): void {
            $blueprint->dropColumn('checksum');
        });
    }
};
