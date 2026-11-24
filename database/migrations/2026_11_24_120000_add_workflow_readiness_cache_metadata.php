<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            if (! Schema::hasColumn('assets', 'workflow_readiness_checked_at')) {
                $table->timestamp('workflow_readiness_checked_at')->nullable()->after('tests_completed_ok');
            }

            if (! Schema::hasColumn('assets', 'workflow_readiness_basis')) {
                $table->string('workflow_readiness_basis', 16)->nullable()->after('workflow_readiness_checked_at');
            }
        });

        // Existing booleans predate context invalidation and cannot be treated
        // as verified. The deployment runbook rebuilds them before traffic is
        // restored.
        DB::table('assets')->update([
            'tests_completed_ok' => false,
            'workflow_readiness_checked_at' => null,
            'workflow_readiness_basis' => null,
        ]);
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table): void {
            if (Schema::hasColumn('assets', 'workflow_readiness_basis')) {
                $table->dropColumn('workflow_readiness_basis');
            }

            if (Schema::hasColumn('assets', 'workflow_readiness_checked_at')) {
                $table->dropColumn('workflow_readiness_checked_at');
            }
        });
    }
};
