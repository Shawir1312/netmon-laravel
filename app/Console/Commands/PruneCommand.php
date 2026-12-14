<?php

namespace App\Console\Commands;

use App\Models\EventLog;
use App\Models\MetricHistory;
use App\Models\Setting;
use Illuminate\Console\Command;

class PruneCommand extends Command
{
    protected $signature = 'netmon:prune';
    protected $description = 'Hapus riwayat metrik & event lama';

    public function handle(): int
    {
        $n = MetricHistory::where('ts', '<', time() - (int) (Setting::num('history_hours') * 3600))->delete();
        $e = EventLog::where('created_at', '<', now()->subDays(30))->delete();
        $this->info("Riwayat dihapus: $n baris, event: $e");
        return self::SUCCESS;
    }
}
