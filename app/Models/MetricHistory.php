<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MetricHistory extends Model
{
    public $timestamps = false;
    protected $fillable = ['kind', 'ref_id', 'ts', 'cpu', 'mem', 'rx', 'tx'];

    public static function add(string $kind, int $id, array $v): void
    {
        self::query()->create([
            'kind' => $kind, 'ref_id' => $id, 'ts' => time(),
            'cpu' => $v['cpu'] ?? null, 'mem' => $v['mem'] ?? null,
            'rx' => $v['rx'] ?? null, 'tx' => $v['tx'] ?? null,
        ]);
    }

    /** Riwayat dalam N jam, di-downsample agar maksimal ~$points titik. */
    public static function series(string $kind, int $id, float $hours, int $points = 300): array
    {
        $from = time() - (int) ($hours * 3600);
        $rows = self::query()->where('kind', $kind)->where('ref_id', $id)->where('ts', '>=', $from)
            ->orderBy('ts')->get(['ts', 'cpu', 'mem', 'rx', 'tx']);
        $n = $rows->count();
        if ($n <= $points) {
            return $rows->map(fn ($r) => [$r->ts, $r->cpu, $r->mem, $r->rx, $r->tx])->all();
        }
        $bucket = (int) ceil($n / $points);
        $out = [];
        foreach ($rows->chunk($bucket) as $chunk) {
            $avg = fn ($k) => ($c = $chunk->whereNotNull($k))->count() ? round($c->avg($k), 1) : null;
            $out[] = [$chunk->last()->ts, $avg('cpu'), $avg('mem'), $avg('rx'), $avg('tx')];
        }
        return $out;
    }
}
