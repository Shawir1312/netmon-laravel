<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetricHistory extends Model
{
    public $timestamps = false;
    protected $fillable = ['kind', 'ref_id', 'ts', 'cpu', 'mem', 'rx', 'tx', 'disk_r', 'disk_w', 'lat'];

    public static function add(string $kind, int $id, array $v): void
    {
        self::query()->create([
            'kind' => $kind, 'ref_id' => $id, 'ts' => time(),
            'cpu' => $v['cpu'] ?? null, 'mem' => $v['mem'] ?? null,
            'rx' => $v['rx'] ?? null, 'tx' => $v['tx'] ?? null,
            'disk_r' => $v['disk_r'] ?? null, 'disk_w' => $v['disk_w'] ?? null, 'lat' => $v['lat'] ?? null,
        ]);
    }

    /**
     * Riwayat dalam N jam, di-downsample (rata-rata per bucket waktu) agar maksimal ~$points titik.
     * Format baris: [ts, cpu, mem, rx, tx, disk_r, disk_w, lat]
     */
    public static function series(string $kind, int $id, float $hours, int $points = 300): array
    {
        return self::bucketed(self::query()->where('kind', $kind)->where('ref_id', $id), $hours, $points);
    }

    /** Rata-rata gabungan beberapa perangkat (dipakai grafik trend overview). */
    public static function aggregate(string $kind, array $ids, float $hours, int $points = 144, bool $sumTraffic = true): array
    {
        if (! $ids) return [];
        $from = time() - (int) ($hours * 3600);
        $bucket = max(1, (int) ceil($hours * 3600 / $points));
        $rows = self::query()->where('kind', $kind)->whereIn('ref_id', $ids)->where('ts', '>=', $from)->get(['ref_id', 'ts', 'cpu', 'rx', 'tx', 'lat']);
        // rata-rata per perangkat per bucket, lalu CPU = rata-rata antar perangkat, trafik = jumlah antar perangkat
        $per = [];
        foreach ($rows as $r) {
            $k = intdiv($r->ts, $bucket) * $bucket;
            foreach (['cpu', 'rx', 'tx', 'lat'] as $f) {
                if ($r->$f !== null) $per[$k][$r->ref_id][$f][] = $r->$f;
            }
        }
        ksort($per);
        $out = [];
        foreach ($per as $k => $devs) {
            $acc = ['cpu' => [], 'rx' => [], 'tx' => [], 'lat' => []];
            foreach ($devs as $f) {
                foreach ($f as $name => $vals) $acc[$name][] = array_sum($vals) / count($vals);
            }
            $mean = fn ($a) => $a ? round(array_sum($a) / count($a), 1) : null;
            $sum = fn ($a) => $a ? array_sum($a) : null;
            $out[] = [$k, $mean($acc['cpu']), $sumTraffic ? $sum($acc['rx']) : $mean($acc['rx']), $sumTraffic ? $sum($acc['tx']) : $mean($acc['tx']), $mean($acc['lat'])];
        }
        return $out;
    }

    private static function bucketed($query, float $hours, int $points): array
    {
        $from = time() - (int) ($hours * 3600);
        $rows = $query->where('ts', '>=', $from)->orderBy('ts')->get(['ts', 'cpu', 'mem', 'rx', 'tx', 'disk_r', 'disk_w', 'lat']);
        $cols = ['cpu', 'mem', 'rx', 'tx', 'disk_r', 'disk_w', 'lat'];
        if ($rows->count() <= $points) {
            return $rows->map(fn ($r) => array_merge([$r->ts], array_map(fn ($c) => $r->$c, $cols)))->all();
        }
        $bucket = max(1, (int) ceil($hours * 3600 / $points));
        $out = [];
        foreach ($rows->groupBy(fn ($r) => intdiv($r->ts, $bucket) * $bucket) as $k => $chunk) {
            $row = [$k];
            foreach ($cols as $c) {
                $v = $chunk->whereNotNull($c);
                $row[] = $v->count() ? round($v->avg($c), 1) : null;
            }
            $out[] = $row;
        }
        return $out;
    }
}
