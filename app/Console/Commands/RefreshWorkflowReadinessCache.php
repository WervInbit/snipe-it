<?php

namespace App\Console\Commands;

use App\Models\Asset;
use Illuminate\Console\Command;

class RefreshWorkflowReadinessCache extends Command
{
    protected $signature = 'workflow:refresh-readiness-cache {--chunk=100 : Assets processed per database batch}';

    protected $description = 'Rebuild cached workflow readiness for active assets without creating audit history.';

    public function handle(): int
    {
        $chunkSize = (int) $this->option('chunk');

        if ($chunkSize < 1 || $chunkSize > 1000) {
            $this->error('The --chunk value must be between 1 and 1000.');

            return self::INVALID;
        }

        $total = Asset::query()->count();
        $bar = $this->output->createProgressBar($total);
        $bar->start();

        Asset::query()->chunkById($chunkSize, function ($assets) use ($bar): void {
            foreach ($assets as $asset) {
                $asset->refreshTestCompletionFlag(quiet: true);
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf('Rebuilt workflow readiness for %d active assets.', $total));

        return self::SUCCESS;
    }
}
