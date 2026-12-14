<?php

namespace App\Console\Commands;

use App\Models\Mikrotik;
use App\Models\Setting;
use App\Services\AlertManager;
use App\Services\MikrotikPoller;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class PollCommand extends Command
{
    protected $signature = 'netmon:poll
        {--duration=0 : Ulangi polling selama N detik (dipakai scheduler, mis. 55)}
        {--loop : Jalan terus (untuk systemd/supervisor)}';

    protected $description = 'Polling semua MikroTik & cek status/alert server';

    public function handle(MikrotikPoller $poller, AlertManager $alerts): int
    {
        $start = time();
        $duration = (int) $this->option('duration');
        do {
            $cycle = microtime(true);
            foreach (Mikrotik::where('enabled', true)->get() as $m) {
                $r = $poller->poll($m);
                $this->line(sprintf('[%s] %-20s %s', now()->format('H:i:s'), $m->name, $r['ok'] ? 'OK' : 'GAGAL: '.$r['error']));
            }
            $alerts->checkAll();
            Cache::put('netmon.last_poll', time(), 86400);

            if (! $this->option('loop') && ! $duration) break;
            Cache::forget('netmon.settings');
            $wait = max(5, (int) Setting::num('poll_interval')) - (microtime(true) - $cycle);
            if ($duration && (time() - $start + max(0, $wait)) >= $duration) break;
            if ($wait > 0) usleep((int) ($wait * 1e6));
        } while (true);

        return self::SUCCESS;
    }
}
