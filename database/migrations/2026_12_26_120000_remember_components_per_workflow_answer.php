<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('workflow_results') && ! Schema::hasColumn('workflow_results', 'component_snapshot')) {
            Schema::table('workflow_results', function (Blueprint $table): void {
                $table->json('component_snapshot')->nullable();
            });
        }

        if (Schema::hasTable('workflow_legacy_attestations')) {
            Schema::table('workflow_legacy_attestations', function (Blueprint $table): void {
                if (! Schema::hasColumn('workflow_legacy_attestations', 'component_snapshot')) {
                    $table->json('component_snapshot')->nullable();
                }

                if (! Schema::hasColumn('workflow_legacy_attestations', 'expected_value')) {
                    $table->text('expected_value')->nullable();
                }
            });
        }

        // The stored list state was worked out under the old rule, where any
        // edit cancelled a whole run. Clearing the verification time makes the
        // refresh command judge every asset again; nothing else is touched.
        if (Schema::hasColumn('assets', 'workflow_readiness_checked_at')) {
            DB::table('assets')->update(['workflow_readiness_checked_at' => null]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('workflow_legacy_attestations')) {
            Schema::table('workflow_legacy_attestations', function (Blueprint $table): void {
                foreach (['component_snapshot', 'expected_value'] as $column) {
                    if (Schema::hasColumn('workflow_legacy_attestations', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasColumn('workflow_results', 'component_snapshot')) {
            Schema::table('workflow_results', function (Blueprint $table): void {
                $table->dropColumn('component_snapshot');
            });
        }
    }
};
