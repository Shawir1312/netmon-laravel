<?php

namespace App\Services;

use App\Models\EventLog;
use App\Models\Mikrotik;
use App\Models\Server;
use Illuminate\Database\Eloquent\Model;

/** Mendeteksi perubahan status lalu mencatat event & mengirim notifikasi Telegram. */
class AlertManager
{
    public function __construct(private Telegram $telegram) {}

    public function checkAll(): void
    {
        foreach (Server::all() as $s) {
            $this->process($s, $s->label(), Health::server($s));
        }
        foreach (Mikrotik::all() as $m) {
            $this->process($m, $m->label(), Health::mikrotik($m));
        }
    }

    public function process(Model $item, string $label, array $ev): void
    {
        if (in_array($ev['status'], ['disabled', 'pending'])) {
            if ($item->alert_state !== null) $item->forceFill(['alert_state' => null])->saveQuietly();
            return;
        }
        $prev = $item->alert_state;
        $keys = array_values(array_map(fn ($i) => $i['key'], array_filter($ev['issues'], fn ($i) => empty($i['soft']))));
        $state = ['status' => $ev['status'], 'issues' => $keys];
        if ($prev == $state) return;
        $item->forceFill(['alert_state' => $state])->saveQuietly();
        if (! $prev) return; // status pertama, jangan kirim notifikasi

        $events = []; // [level, judul telegram, pesan]
        $prevOffline = $prev['status'] === 'offline';
        $nowOffline = $ev['status'] === 'offline';
        if (! $prevOffline && $nowOffline) {
            $events[] = ['down', '🔴 <b>DOWN</b>', $ev['issues'][0]['msg'] ?? 'Tidak dapat dihubungi'];
        } elseif ($prevOffline && ! $nowOffline) {
            $events[] = ['up', '🟢 <b>UP</b>', 'Kembali online'];
        }
        if (! $prevOffline && ! $nowOffline) {
            foreach ($ev['issues'] as $i) {
                if (empty($i['soft']) && ! in_array($i['key'], $prev['issues'])) $events[] = ['warn', '⚠️ <b>PERINGATAN</b>', $i['msg']];
            }
            foreach ($prev['issues'] as $k) {
                if (! in_array($k, $keys) && $k !== 'offline') $events[] = ['ok', '✅ <b>NORMAL</b>', self::keyLabel($k).' sudah normal'];
            }
        }
        foreach ($events as [$level, $title, $msg]) {
            EventLog::create(['level' => $level, 'subject' => $label, 'message' => $msg]);
            $this->telegram->send($title.' — '.e($label)."\n".e($msg));
        }
    }

    private static function keyLabel(string $k): string
    {
        return match (true) {
            $k === 'cpu' => 'CPU', $k === 'mem' => 'RAM', $k === 'temp' => 'Suhu', $k === 'wan' => 'Link WAN',
            str_starts_with($k, 'disk:') => 'Disk '.substr($k, 5),
            str_starts_with($k, 'svc:') => 'Service '.substr($k, 4),
            default => $k,
        };
    }
}
