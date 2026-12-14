<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class InterfaceHistory extends Model
{
    public $timestamps = false;
    protected $fillable = ['mikrotik_id', 'name', 'ts', 'rx', 'tx'];

    /**
     * Riwayat semua interface satu router dalam N jam, di-downsample (rata-rata per bucket).
     * @return array<string, array{ts:int[], rx:array, tx:array, now_rx:?float, now_tx:?float, avg_rx:?float, avg_tx:?float, peak_rx:?float, peak_tx:?float}>
     */
    public static function seriesFor(int $mikrotikId, float $hours, int $points = 240): array
    {
        $from = time() - (int) ($hours * 3600);
        $bucket = max(1, (int) ceil($hours * 3600 / $points));
        $rows = self::query()->where('mikrotik_id', $mikrotikId)->where('ts', '>=', $from)
            ->orderBy('ts')->get(['name', 'ts', 'rx', 'tx']);

        $out = [];
        foreach ($rows->groupBy('name') as $name => $list) {
            $b = [];
            foreach ($list as $r) {
                $k = intdiv($r->ts, $bucket) * $bucket;
                $b[$k][0][] = $r->rx;
                $b[$k][1][] = $r->tx;
            }
            $avg = fn ($a) => ($a = array_filter($a, fn ($v) => $v !== null)) ? array_sum($a) / count($a) : null;
            $rxs = $list->pluck('rx')->filter(fn ($v) => $v !== null);
            $txs = $list->pluck('tx')->filter(fn ($v) => $v !== null);
            $last = $list->last();
            $out[$name] = [
                'ts' => array_keys($b),
                'rx' => array_map(fn ($v) => $avg($v[0]), array_values($b)),
                'tx' => array_map(fn ($v) => $avg($v[1]), array_values($b)),
                'now_rx' => $last->rx, 'now_tx' => $last->tx,
                'avg_rx' => $rxs->avg(), 'avg_tx' => $txs->avg(),
                'peak_rx' => $rxs->max(), 'peak_tx' => $txs->max(),
            ];
        }
        return $out;
    }
}
