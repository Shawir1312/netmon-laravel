<?php

namespace App\Console\Commands;

use App\Models\EventLog;
use App\Models\InterfaceHistory;
use App\Models\MetricHistory;
use App\Models\Setting;
use Illuminate\Console\Command;

class PruneCommand extends Command
{
    protected $signature = 'netmon:prune';
    protected $description = 'Hapus riwayat metrik & event lama';

    public function handle(): int
    {
        $cut = time() - (int) (Setting::num('history_hours') * 3600);
        $n = MetricHistory::where('ts', '<', $cut)->delete();
        $n += InterfaceHistory::where('ts', '<', $cut)->delete();
        $e = EventLog::where('created_at', '<', now()->subDays(30))->delete();
        $this->info("Riwayat dihapus: $n baris, event: $e");
        return self::SUCCESS;
    }
}
