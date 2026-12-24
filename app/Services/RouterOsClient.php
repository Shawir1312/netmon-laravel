<?php

namespace App\Services;

use RuntimeException;

/**
 * Klien minimal RouterOS API (port 8728, atau API-SSL 8729).
 * Mendukung RouterOS v6 (termasuk login challenge lama) dan v7.
 */
class RouterOsClient
{
    /** @var resource|null */
    private $sock = null;

    public function __construct(
        private string $host,
        private int $port = 8728,
        private bool $tls = false,
        private int $timeout = 10,
    ) {}

    public function connect(): void
    {
        $ctx = stream_context_create(['ssl' => [
            'verify_peer' => false, 'verify_peer_name' => false, 'allow_self_signed' => true,
            'security_level' => 0, 'ciphers' => 'DEFAULT@SECLEVEL=0',
        ]]);
        $host = str_contains($this->host, ':') && ! str_starts_with($this->host, '[') ? "[{$this->host}]" : $this->host;
        $uri = ($this->tls ? 'tls://' : 'tcp://').$host.':'.$this->port;
        $sock = @stream_socket_client($uri, $errno, $errstr, $this->timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (! $sock) {
            throw new RuntimeException("Tidak bisa terhubung ke {$this->host}:{$this->port} - ".($errstr ?: "error $errno"));
        }
        stream_set_timeout($sock, $this->timeout);
        $this->sock = $sock;
    }

    public function login(string $user, string $password): void
    {
        $r = $this->talk(['/login', '=name='.$user, '=password='.$password]);
        if (isset($r['done']['ret'])) {
            // Login metode lama (RouterOS < 6.43): challenge MD5
            $chal = hex2bin($r['done']['ret']);
            $md5 = md5(chr(0).$password.$chal);
            $this->talk(['/login', '=name='.$user, '=response=00'.$md5]);
        }
    }

    /** @return array<int, array<string,string>> */
    public function print(string $cmd, array $args = []): array
    {
        return $this->talk(array_merge([$cmd], $args))['replies'];
    }

    public function count(string $cmd): ?int
    {
        try {
            $r = $this->talk([$cmd, '=count-only=']);
            return isset($r['done']['ret']) ? (int) $r['done']['ret'] : null;
        } catch (RuntimeException) {
            return null;
        }
    }

    /**
     * Ping dari router: /ping address=.. count=.. -> ['avg','min','max' (ms), 'loss' (%), 'sent', 'received'].
     * Butuh policy "test" pada user API.
     */
    public function ping(string $address, int $count = 3): array
    {
        $args = ['=address='.$address, '=count='.$count];
        try {
            $rows = $this->print('/ping', array_merge($args, ['=interval=200ms']));
        } catch (RouterOsTrap $e) {
            // izin kurang -> lempar lagi; format interval ditolak (RouterOS lama) -> ulang tanpa interval
            if (stripos($e->getMessage(), 'permission') !== false) throw $e;
            $rows = $this->print('/ping', $args);
        }
        $last = [];
        $times = [];
        foreach ($rows as $r) {
            if (isset($r['sent'])) $last = $r;
            if (isset($r['time'])) $times[] = self::parseMs($r['time']);
        }
        $sent = (int) ($last['sent'] ?? $count);
        $recv = (int) ($last['received'] ?? count($times));
        $loss = isset($last['packet-loss']) ? (float) $last['packet-loss'] : ($sent ? round(100 * (1 - $recv / $sent)) : 100);
        $avg = isset($last['avg-rtt']) ? self::parseMs($last['avg-rtt']) : ($times ? array_sum($times) / count($times) : null);
        return [
            'avg' => $recv > 0 && $avg !== null ? round($avg, 1) : null,
            'min' => isset($last['min-rtt']) && $recv > 0 ? round(self::parseMs($last['min-rtt']), 1) : ($times ? round(min($times), 1) : null),
            'max' => isset($last['max-rtt']) && $recv > 0 ? round(self::parseMs($last['max-rtt']), 1) : ($times ? round(max($times), 1) : null),
            'loss' => $loss, 'sent' => $sent, 'received' => $recv,
        ];
    }

    /** "12ms345us", "1s5ms", "345us", "12ms", "0.5" -> milidetik */
    public static function parseMs(string $v): float
    {
        if (is_numeric($v)) return (float) $v;
        $ms = 0.0;
        preg_match_all('/([\d.]+)(ms|us|s|m)/', $v, $m, PREG_SET_ORDER);
        foreach ($m as [, $n, $u]) {
            $ms += (float) $n * ['s' => 1000, 'ms' => 1, 'us' => 0.001, 'm' => 60000][$u];
        }
        return $ms;
    }

    /** Kirim satu perintah dan baca sampai !done. */
    public function talk(array $words): array
    {
        if (! $this->sock) {
            throw new RuntimeException('Belum terhubung');
        }
        $this->writeSentence($words);
        $replies = [];
        $trap = null;
        while (true) {
            $sentence = $this->readSentence();
            $type = $sentence[0] ?? '';
            $attrs = $this->attrs(array_slice($sentence, 1));
            switch ($type) {
                case '!re':
                    $replies[] = $attrs;
                    break;
                case '!trap':
                    $trap = $attrs['message'] ?? 'Perintah ditolak router';
                    break;
                case '!fatal':
                    $this->close();
                    throw new RuntimeException($sentence[1] ?? 'Fatal error dari router');
                case '!done':
                    if ($trap !== null) {
                        throw new RouterOsTrap($trap);
                    }
                    return ['replies' => $replies, 'done' => $attrs];
            }
        }
    }

    public function close(): void
    {
        if ($this->sock) {
            @fclose($this->sock);
            $this->sock = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    // ---------------------------------------------------------------- protokol

    private function writeSentence(array $words): void
    {
        $buf = '';
        foreach ($words as $w) {
            $buf .= self::encodeLength(strlen($w)).$w;
        }
        $buf .= "\0";
        $len = strlen($buf);
        for ($written = 0; $written < $len; $written += $n) {
            $n = @fwrite($this->sock, substr($buf, $written));
            if ($n === false || $n === 0) {
                throw new RuntimeException('Gagal menulis ke router');
            }
        }
    }

    private function readSentence(): array
    {
        $words = [];
        while (true) {
            $len = $this->readLength();
            if ($len === 0) {
                return $words;
            }
            $words[] = $this->readBytes($len);
        }
    }

    private function readLength(): int
    {
        $b = ord($this->readBytes(1));
        if (($b & 0x80) === 0) {
            return $b;
        }
        if (($b & 0xC0) === 0x80) {
            return (($b & 0x3F) << 8) | ord($this->readBytes(1));
        }
        if (($b & 0xE0) === 0xC0) {
            $x = $this->readBytes(2);
            return (($b & 0x1F) << 16) | (ord($x[0]) << 8) | ord($x[1]);
        }
        if (($b & 0xF0) === 0xE0) {
            $x = $this->readBytes(3);
            return (($b & 0x0F) << 24) | (ord($x[0]) << 16) | (ord($x[1]) << 8) | ord($x[2]);
        }
        if ($b === 0xF0) {
            return unpack('N', $this->readBytes(4))[1];
        }
        throw new RuntimeException('Panjang kata RouterOS tidak valid');
    }

    private function readBytes(int $n): string
    {
        $out = '';
        while (strlen($out) < $n) {
            $chunk = fread($this->sock, $n - strlen($out));
            if ($chunk === false || $chunk === '') {
                $meta = stream_get_meta_data($this->sock);
                throw new RuntimeException(! empty($meta['timed_out']) ? 'Timeout menunggu jawaban router' : 'Koneksi ditutup router');
            }
            $out .= $chunk;
        }
        return $out;
    }

    public static function encodeLength(int $n): string
    {
        if ($n < 0x80) return chr($n);
        if ($n < 0x4000) return chr(($n >> 8) | 0x80).chr($n & 0xFF);
        if ($n < 0x200000) return chr(($n >> 16) | 0xC0).chr(($n >> 8) & 0xFF).chr($n & 0xFF);
        if ($n < 0x10000000) return chr(($n >> 24) | 0xE0).chr(($n >> 16) & 0xFF).chr(($n >> 8) & 0xFF).chr($n & 0xFF);
        return chr(0xF0).pack('N', $n);
    }

    private function attrs(array $words): array
    {
        $o = [];
        foreach ($words as $w) {
            if (isset($w[0]) && $w[0] === '=') {
                $i = strpos($w, '=', 1);
                if ($i !== false) {
                    $o[substr($w, 1, $i - 1)] = substr($w, $i + 1);
                }
            }
        }
        return $o;
    }

    /** "1w2d03:04:05" atau "1w2d3h4m5s" -> detik */
    public static function parseUptime(?string $s): ?int
    {
        if (! $s) return null;
        $total = 0;
        if (preg_match('/(\d+):(\d+):(\d+)$/', $s, $m, PREG_OFFSET_CAPTURE)) {
            $total += $m[1][0] * 3600 + $m[2][0] * 60 + $m[3][0];
            $s = substr($s, 0, $m[0][1]);
        }
        $units = ['w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];
        preg_match_all('/(\d+)([wdhms])/', $s, $mm, PREG_SET_ORDER);
        foreach ($mm as $m) {
            $total += (int) $m[1] * $units[$m[2]];
        }
        return $total;
    }
}
