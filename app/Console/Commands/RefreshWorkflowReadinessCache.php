<?php

namespace App\Console\Commands;

use App\Models\Asset;
use App\Services\PostSwapCheckService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RefreshWorkflowReadinessCache extends Command
{
    protected $signature = 'workflow:refresh-readiness-cache
        {--chunk=100 : Assets processed per database batch}
        {--stale : Only assets whose stored state was cleared by a change}
        {--max-seconds=0 : Stop after this many seconds and leave the rest for the next run}';

    protected $description = 'Rebuild cached workflow readiness for active assets without creating audit history.';

    public function handle(): int
    {
        $chunkSize = (int) $this->option('chunk');
        $maxSeconds = (int) $this->option('max-seconds');

        if ($chunkSize < 1 || $chunkSize > 1000) {
            $this->error('The --chunk value must be between 1 and 1000.');

            return self::INVALID;
        }

        $assets = Asset::query()
            ->when($this->option('stale'), fn ($query) => $query->whereNull('workflow_readiness_checked_at'))
            ->toBase();
        $bar = $this->output->createProgressBar((clone $assets)->count());
        $deadline = $maxSeconds > 0 ? now()->addSeconds($maxSeconds) : null;
        $rebuilt = 0;
        $failed = 0;

        $assets->select('id')->chunkById($chunkSize, function ($rows) use ($bar, $deadline, &$rebuilt, &$failed) {
            foreach ($rows as $row) {
                if ($deadline && now()->greaterThanOrEqualTo($deadline)) {
                    return false;
                }

                try {
                    $this->refreshAsset((int) $row->id);
                    $rebuilt++;
                } catch (Throwable $exception) {
                    // One broken asset must not keep the others from refreshing,
                    // nor come back every minute: it stays "not ready" instead.
                    report($exception);
                    DB::table('assets')->where('id', $row->id)->update([
                        'tests_completed_ok' => false,
                        'workflow_readiness_checked_at' => now(),
                        'workflow_readiness_basis' => null,
                    ]);
                    $failed++;
                }

                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf('Rebuilt workflow readiness for %d active assets.', $rebuilt));

        if ($failed > 0) {
            $this->error(sprintf('%d assets could not be rebuilt; see the application log.', $failed));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * Saving a check or changing a part locks the same row, so a refresh never
     * overwrites a newer state with one it worked out a moment earlier.
     */
    private function refreshAsset(int $assetId): void
    {
        DB::transaction(function () use ($assetId): void {
            $asset = Asset::query()->lockForUpdate()->find($assetId);

            if ($asset) {
                app(PostSwapCheckService::class)->settle($asset);
                $asset->refreshTestCompletionFlag(quiet: true);
            }
        }, attempts: 3);
    }
}
