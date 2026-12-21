<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_settings', function (Blueprint $table) {
            $table->string('host_checkout_path')->nullable();
            $table->boolean('scheduled_deploy_enabled')->default(false);
            $table->string('scheduled_deploy_cron')->nullable();
            $table->boolean('requires_manual_migration')->default(false);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE application_settings ALTER COLUMN is_auto_deploy_enabled SET DEFAULT false');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE application_settings ALTER COLUMN is_auto_deploy_enabled SET DEFAULT true');
        }

        Schema::table('application_settings', function (Blueprint $table) {
            $table->dropColumn([
                'host_checkout_path',
                'scheduled_deploy_enabled',
                'scheduled_deploy_cron',
                'requires_manual_migration',
            ]);
        });
    }
};
