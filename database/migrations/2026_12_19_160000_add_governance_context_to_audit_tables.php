<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('admin_logs')) {
            Schema::table('admin_logs', function (Blueprint $table): void {
                if (!Schema::hasColumn('admin_logs', 'reason')) {
                    $table->text('reason')->nullable();
                }
                if (!Schema::hasColumn('admin_logs', 'actor_name_snapshot')) {
                    $table->string('actor_name_snapshot', 255)->nullable();
                }
                if (!Schema::hasColumn('admin_logs', 'actor_role_snapshot')) {
                    $table->string('actor_role_snapshot', 255)->nullable();
                }
                if (!Schema::hasColumn('admin_logs', 'correlation_id')) {
                    $table->string('correlation_id', 64)->nullable();
                    $table->index('correlation_id', 'admin_logs_correlation_id_index');
                }
            });
        }

        if (Schema::hasTable('security_events')) {
            Schema::table('security_events', function (Blueprint $table): void {
                if (!Schema::hasColumn('security_events', 'correlation_id')) {
                    $table->string('correlation_id', 64)->nullable();
                    $table->index('correlation_id', 'security_events_correlation_id_index');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('security_events') && Schema::hasColumn('security_events', 'correlation_id')) {
            Schema::table('security_events', function (Blueprint $table): void {
                $table->dropIndex('security_events_correlation_id_index');
                $table->dropColumn('correlation_id');
            });
        }

        if (Schema::hasTable('admin_logs')) {
            Schema::table('admin_logs', function (Blueprint $table): void {
                if (Schema::hasColumn('admin_logs', 'correlation_id')) {
                    $table->dropIndex('admin_logs_correlation_id_index');
                }

                $columns = array_values(array_filter(
                    ['reason', 'actor_name_snapshot', 'actor_role_snapshot', 'correlation_id'],
                    fn (string $column): bool => Schema::hasColumn('admin_logs', $column),
                ));

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
