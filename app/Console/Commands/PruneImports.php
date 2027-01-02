<?php

namespace App\Console\Commands;

use App\Models\ImportBatch;
use Illuminate\Console\Command;

class PruneImports extends Command
{
    protected $signature = 'kss:prune-imports {--days=7}';

    protected $description = 'Discard import previews that were never confirmed and delete their stored rows';

    public function handle(): int
    {
        $cutoff = now()->subDays((int) $this->option('days'));

        $batches = ImportBatch::where('status', 'analysed')->where('created_at', '<', $cutoff)->get();

        foreach ($batches as $batch) {
            $batch->rows()->delete();
            $batch->update(['status' => 'discarded']);
        }

        $this->info("Discarded {$batches->count()} old import preview(s).");

        return self::SUCCESS;
    }
}