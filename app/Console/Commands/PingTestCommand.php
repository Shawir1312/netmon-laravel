<?php

namespace App\Console\Commands;

use App\Models\Mikrotik;
use App\Models\Server;
use App\Models\Setting;
use App\Services\RouterOsClient;
use Illuminate\Console\Command;
use Throwable;

/** Diagnosa ping: jalankan ping langsung dari tiap MikroTik dan tampilkan hasil ping terakhir dari agent server. */
class PingTestCommand extends Command
{
    protected $signature = 'netmon:ping-test {--target= : Alamat ping (default dari Pengaturan)}';

    protected $description = 'Cek apakah ping internet dari MikroTik & server lokal berjalan';

    public function handle(): int
    {
        $target = $this->option('target') ?: (string) Setting::get('ping_target', '8.8.8.8');
        $this->info("Target ping: {$target}");

        $this->newLine();
        $this->line('<options=bold>MikroTik</>');
        foreach (Mikrotik::where('enabled', true)->get() as $m) {
            $api = new RouterOsClient($m->host, $m->port ?: ($m->use_tls ? 8729 : 8728), (bool) $m->use_tls, 15);
            try {
                $api->connect();
                $api->login($m->username, (string) $m->password);
                $raw = $api->print('/ping', ['=address='.$target, '=count=2']);
                $api->close();
                $last = end($raw) ?: [];
                $this->line(sprintf('  %-24s OK  %s', $m->name, json_encode($last, JSON_UNESCAPED_SLASHES)));
            } catch (Throwable $e) {
                $api->close();
                $msg = $e->getMessage();
                $hint = stripos($msg, 'permission') !== false
                    ? ' -> tambahkan policy test: /user group set '.'<group-user-api>'.' policy=read,api,test'
                    : '';
                $this->line(sprintf('  %-24s <fg=red>GAGAL</> %s%s', $m->name, $msg, $hint));
            }
            $saved = $m->fresh()->last_data['ping'] ?? null;
            $this->line('  '.str_repeat(' ', 24).' tersimpan dari polling terakhir: '.($saved ? json_encode($saved) : '<fg=yellow>belum ada (scheduler belum jalan dengan versi baru?)</>'));
        }

        $this->newLine();
        $this->line('<options=bold>Server lokal (agent)</>');
        foreach (Server::where('enabled', true)->where('type', '!=', 'vps')->get() as $s) {
            $d = $s->last_data ?? [];
            $ver = $d['agent_version'] ?? '?';
            $ping = $d['ping'] ?? null;
            $state = $ping ? json_encode($ping) : (version_compare($ver, '1.3.0', '<') ? "<fg=yellow>agent v{$ver} belum mendukung ping -> jalankan ulang perintah instalasi agent di server ini</>" : '<fg=yellow>agent belum mengirim data ping</>');
            $this->line(sprintf('  %-24s agent v%s, lapor %s: %s', $s->name, $ver, $s->last_seen?->diffForHumans() ?? 'belum pernah', $state));
        }
        return self::SUCCESS;
    }
}
