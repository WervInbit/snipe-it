<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('workflow_runs')) {
            Schema::table('workflow_runs', function (Blueprint $table): void {
                if (! Schema::hasColumn('workflow_runs', 'purpose')) {
                    $table->string('purpose', 32)->nullable();
                }

                if (! Schema::hasColumn('workflow_runs', 'finished_steps')) {
                    $table->json('finished_steps')->nullable();
                }

                if (! Schema::hasColumn('workflow_runs', 'passed_at')) {
                    $table->timestamp('passed_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('workflow_results')) {
            Schema::table('workflow_results', function (Blueprint $table): void {
                if (! Schema::hasColumn('workflow_results', 'replaced_at')) {
                    $table->timestamp('replaced_at')->nullable();
                }

                if (! Schema::hasColumn('workflow_results', 'stand_in_components')) {
                    $table->json('stand_in_components')->nullable();
                }
            });
        }

        // Earlier work can only be accepted for a whole workflow at once, so
        // that is what every existing row stands for.
        if (Schema::hasTable('workflow_legacy_attestations')
            && ! Schema::hasColumn('workflow_legacy_attestations', 'whole_workflow')) {
            Schema::table('workflow_legacy_attestations', function (Blueprint $table): void {
                $table->boolean('whole_workflow')->default(true);
            });
        }

        if (Schema::hasTable('workflow_runs') && Schema::hasTable('workflow_results')) {
            $this->rememberFinishedWork();
        }
    }

    /**
     * The earlier version runs on this database as it is, so going back to it
     * needs no rollback. A rollback loses which lines are about a replaced part.
     */
    public function down(): void
    {
        foreach ([
            'workflow_runs' => ['purpose', 'finished_steps', 'passed_at'],
            'workflow_results' => ['replaced_at', 'stand_in_components'],
            'workflow_legacy_attestations' => ['whole_workflow'],
        ] as $tableName => $columns) {
            foreach ($columns as $column) {
                if (Schema::hasColumn($tableName, $column)) {
                    Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn($column));
                }
            }
        }
    }

    /**
     * Work that was finished before this update stays finished. Its steps are
     * the ones it has a line or accepted earlier work for, and whether each one
     * was required is what decided that it was finished. A list with a failure
     * or an open step is not finished, also when an older version set its time.
     *
     * This can run again: after the earlier version was used for a while on this
     * database, it adds what was finished in the meantime.
     */
    private function rememberFinishedWork(): void
    {
        $requiredSteps = DB::table('workflow_profile_items')->pluck('is_required', 'id');

        DB::table('workflow_runs')
            ->whereNotNull('finished_at')
            ->whereNotNull('workflow_profile_id')
            ->whereNull('finished_steps')
            ->select(['id', 'finished_at', 'legacy_attestation_snapshot'])
            ->chunkById(500, function (Collection $runs) use ($requiredSteps): void {
                $lines = DB::table('workflow_results')
                    ->whereIn('workflow_run_id', $runs->pluck('id'))
                    ->whereNotNull('workflow_profile_item_id')
                    ->whereNull('replaced_at')
                    ->get(['workflow_run_id', 'workflow_profile_item_id', 'is_required', 'status'])
                    ->groupBy('workflow_run_id');

                foreach ($runs as $run) {
                    $steps = [];
                    $passed = [];

                    foreach (json_decode((string) $run->legacy_attestation_snapshot, true) ?: [] as $accepted) {
                        $stepId = (int) $accepted['workflow_profile_item_id'];
                        $steps[$stepId] = (bool) $requiredSteps->get($stepId, true);
                        $passed[$stepId] = true;
                    }

                    foreach ($lines->get($run->id, collect()) as $line) {
                        $stepId = (int) $line->workflow_profile_item_id;
                        $steps[$stepId] = (bool) $line->is_required;
                        $passed[$stepId] = ($passed[$stepId] ?? true) && $line->status === 'pass';
                    }

                    // Without required steps every step decides.
                    $deciding = array_filter($steps) ?: $steps;

                    if ($steps === [] || in_array(false, array_intersect_key($passed, $deciding), true)) {
                        continue;
                    }

                    ksort($steps);
                    DB::table('workflow_runs')->where('id', $run->id)->update([
                        'finished_steps' => json_encode($steps, JSON_FORCE_OBJECT),
                        'passed_at' => $run->finished_at,
                    ]);
                }
            });
    }
};
