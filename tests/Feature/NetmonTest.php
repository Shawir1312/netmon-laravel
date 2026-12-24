<?php

namespace Tests\Feature;

use App\Models\EventLog;
use App\Models\Mikrotik;
use App\Models\Server;
use App\Models\User;
use App\Services\RouterOsClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NetmonTest extends TestCase
{
    use RefreshDatabase;

    private function report(Server $s, array $extra = [])
    {
        return $this->withToken($s->token)->postJson('/api/agent/report', array_merge([
            'hostname' => 'srv1', 'os' => 'Ubuntu 24.04', 'cpu' => 12.5, 'cores' => 4, 'uptime' => 3600,
            'mem_total' => 8e9, 'mem_used' => 2e9, 'disks' => [['mount' => '/', 'fs' => 'ext4', 'total' => 1e11, 'used' => 3e10]],
            'services' => [['name' => 'nginx', 'state' => 'active']],
        ], $extra));
    }

    public function test_public_monitor_tanpa_login_dan_tidak_membocorkan_ip(): void
    {
        Server::create(['name' => 'Publik', 'type' => 'vps', 'host' => '10.9.9.9', 'is_public' => true, 'enabled' => true]);
        Server::create(['name' => 'Rahasia', 'type' => 'local', 'is_public' => false, 'enabled' => true]);
        Mikrotik::create(['name' => 'RB', 'host' => '10.8.8.8', 'username' => 'u', 'password' => 'p', 'is_public' => true, 'enabled' => true]);

        config(['cache.stores.array.serialize' => true]); // tiru cache produksi (database/file)
        EventLog::create(['level' => 'down', 'subject' => 'x', 'message' => 'y']);
        $this->get('/')->assertOk()->assertSee('Monitor');
        $this->getJson('/status.json')->assertOk();
        $json = $this->getJson('/status.json')->assertOk()->json(); // panggilan ke-2 dari cache
        $this->assertIsList($json['events']);
        $this->assertSame('down', $json['events'][0]['level']);
        $this->assertSame(['Publik'], array_column($json['servers'], 'name'));
        $this->assertCount(1, $json['mikrotiks']);
        $this->assertStringNotContainsString('10.9.9.9', json_encode($json));
        $this->assertStringNotContainsString('10.8.8.8', json_encode($json));
    }

    public function test_admin_butuh_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
        $this->get('/admin/settings')->assertRedirect('/login');
    }

    public function test_login_dan_halaman_admin(): void
    {
        $u = User::create(['name' => 'a', 'username' => 'admin', 'email' => 'a@x.id', 'password' => Hash::make('rahasia1')]);
        $this->post('/login', ['username' => 'admin', 'password' => 'salah'])->assertSessionHasErrors('username');
        $this->post('/login', ['username' => 'admin', 'password' => 'rahasia1'])->assertRedirect('/admin');

        $s = Server::create(['name' => 'S1', 'type' => 'local', 'enabled' => true, 'is_public' => true]);
        $m = Mikrotik::create(['name' => 'M1', 'host' => '127.0.0.1', 'port' => 1, 'username' => 'u', 'password' => 'p', 'enabled' => true, 'is_public' => true]);
        foreach (['/admin', '/admin/servers', '/admin/servers/create', "/admin/servers/{$s->id}", "/admin/servers/{$s->id}/edit",
            '/admin/mikrotiks', '/admin/mikrotiks/create', "/admin/mikrotiks/{$m->id}", "/admin/mikrotiks/{$m->id}/edit",
            '/admin/settings', '/admin/account', '/admin/events', '/admin/netmon', "/admin/netmon?id={$m->id}",
            "/admin/netmon/{$m->id}/series?hours=6", "/admin/servers/{$s->id}/history", "/admin/mikrotiks/{$m->id}/history", '/admin/status.json'] as $url) {
            $this->actingAs($u)->get($url)->assertOk();
        }
        $this->assertSame('p', $m->fresh()->password);
        $this->assertNotSame('p', \DB::table('mikrotiks')->value('password')); // tersimpan terenkripsi
    }

    public function test_crud_server_dan_simpan_pengaturan(): void
    {
        $u = User::create(['name' => 'a', 'username' => 'admin', 'email' => 'a@x.id', 'password' => Hash::make('rahasia1')]);
        $this->actingAs($u)->post('/admin/servers', ['name' => 'VPS SG', 'type' => 'vps', 'services' => 'nginx, mysql', 'is_public' => 1, 'enabled' => 1])->assertRedirect();
        $s = Server::firstOrFail();
        $this->assertSame(['nginx', 'mysql'], $s->serviceList());
        $this->assertSame(40, strlen($s->token));

        $this->actingAs($u)->put('/admin/settings', [
            'site_title' => 'NOC Kantor', 'public_refresh' => 10, 'poll_interval' => 20, 'agent_interval' => 15, 'offline_after' => 90,
            'warn_cpu' => 80, 'warn_mem' => 85, 'warn_disk' => 85, 'warn_temp' => 70, 'history_hours' => 24, 'ping_target' => 'google.com', 'warn_ping' => 120, 'warn_loss' => 10,
        ])->assertRedirect();
        $this->get('/')->assertSee('NOC Kantor');
        $this->assertSame('google.com', \App\Models\Setting::get('ping_target'));
        $this->actingAs($u)->put('/admin/settings', ['site_title' => 'x', 'ping_target' => '8.8.8.8; rm -rf /'])->assertSessionHasErrors('ping_target');
    }

    public function test_agent_report_dan_alert(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true])]);
        $s = Server::create(['name' => 'S1', 'type' => 'local', 'services' => 'nginx', 'enabled' => true, 'is_public' => true]);

        $this->withToken('salah')->postJson('/api/agent/report', [])->assertStatus(401);
        $this->report($s)->assertOk()->assertJson(['ok' => true, 'services' => ['nginx']]);
        $this->assertSame('online', \App\Services\Health::server($s->fresh())['status']);

        // service mati -> peringatan + event
        $this->report($s, ['services' => [['name' => 'nginx', 'state' => 'failed']]])->assertOk();
        $this->assertSame('warning', \App\Services\Health::server($s->fresh())['status']);
        $this->assertTrue(EventLog::where('level', 'warn')->where('message', 'like', '%nginx%')->exists());

        // agent berhenti -> offline
        $s->fresh()->forceFill(['last_seen' => now()->subHour()])->save();
        app(\App\Services\AlertManager::class)->checkAll();
        $this->assertTrue(EventLog::where('level', 'down')->exists());
    }

    public function test_riwayat_interface_dan_agregat(): void
    {
        $m = Mikrotik::create(['name' => 'M1', 'host' => '127.0.0.1', 'username' => 'u', 'password' => 'p', 'enabled' => true, 'is_public' => true]);
        $t = time();
        foreach ([[600, 100, 10], [300, 300, 30], [10, 200, 20]] as [$ago, $rx, $tx]) {
            \App\Models\InterfaceHistory::create(['mikrotik_id' => $m->id, 'name' => 'ether1', 'ts' => $t - $ago, 'rx' => $rx, 'tx' => $tx]);
            \App\Models\MetricHistory::create(['kind' => 'mikrotik', 'ref_id' => $m->id, 'ts' => $t - $ago, 'cpu' => 10, 'rx' => $rx, 'tx' => $tx, 'lat' => 5]);
        }
        $s = \App\Models\InterfaceHistory::seriesFor($m->id, 1);
        $this->assertEqualsWithDelta(300, $s['ether1']['peak_rx'], 0.01);
        $this->assertEqualsWithDelta(200, $s['ether1']['now_rx'], 0.01);
        $this->assertEqualsWithDelta(200, $s['ether1']['avg_rx'], 0.01);
        $agg = \App\Models\MetricHistory::aggregate('mikrotik', [$m->id], 1);
        $this->assertNotEmpty($agg);
        $this->assertSame(5.0, (float) $agg[0][4]);
    }

    public function test_agent_install_script(): void
    {
        $s = Server::create(['name' => 'S1', 'type' => 'local', 'enabled' => true, 'is_public' => true]);
        $this->get('/agent/install.sh?token=x')->assertNotFound();
        $this->get('/agent/install.sh?token='.$s->token)->assertOk()->assertSee($s->token, false);
        $this->get('/agent/netmon-agent.py')->assertOk()->assertSee('NetMon agent');
    }

    public function test_routeros_helper(): void
    {
        $this->assertSame(9 * 86400 + 3 * 3600 + 4 * 60 + 5, RouterOsClient::parseUptime('1w2d03:04:05'));
        $this->assertSame(3 * 3600 + 5, RouterOsClient::parseUptime('3h5s'));
        $this->assertSame("\x05", RouterOsClient::encodeLength(5));
        $this->assertSame("\x81\x00", RouterOsClient::encodeLength(0x100));
    }

    public function test_agent_spesifikasi_hardware_disaring(): void
    {
        $s = Server::create(['name' => 'V', 'type' => 'vps', 'enabled' => true, 'is_public' => true]);
        $this->report($s, ['hw' => [
            'cpu' => ['model' => str_repeat('X', 500), 'threads' => 8, 'cores' => 4, 'mhz' => 2400, 'evil' => 'x'],
            'mem' => ['total' => 8e9, 'available' => 6e9, 'jahat' => 1],
            'blk' => [['name' => 'vda', 'size' => 8e10, 'type' => 'Virtual'], ['size' => 1]],
            'virt' => ['virtual' => true, 'platform' => 'KVM'],
        ]])->assertOk();
        $hw = $s->fresh()->last_data['hw'];
        $this->assertSame(120, mb_strlen($hw['cpu']['model']));
        $this->assertArrayNotHasKey('evil', $hw['cpu']);
        $this->assertArrayNotHasKey('jahat', $hw['mem']);
        $this->assertCount(1, $hw['blk']);
        $this->assertTrue($hw['virt']['virtual']);
        $card = \App\Services\Health::serverCard($s->fresh(), true);
        $this->assertSame(8, $card['hw']['cpu']['threads']);
    }

    public function test_sesi_pppoe_dan_hotspot_digabung(): void
    {
        $m = new \ReflectionMethod(\App\Services\MikrotikPoller::class, 'sessions');
        $map = [];
        $prev = ['ts' => 100.0, 'map' => ['hs:AA' => [1000, 2000]]];
        $r = $m->invokeArgs(new \App\Services\MikrotikPoller, [
            [['name' => 'budi', 'address' => '10.0.0.2', 'uptime' => '1h']],
            [['name' => 'budi', 'profile' => '10M'], ['name' => 'ani', 'profile' => '20M'], ['name' => 'off', 'disabled' => 'true']],
            [['user' => 'v1', 'mac-address' => 'AA', 'bytes-in' => '2000', 'bytes-out' => '12000']],
            ['budi' => ['down' => 5000, 'up' => 700]], $prev, 110.0, &$map,
        ]);
        $this->assertSame(1, $r['ppp_offline']);
        $budi = collect($r['ppp'])->firstWhere('name', 'budi');
        $this->assertTrue($budi['online']);
        $this->assertSame('10M', $budi['profile']);
        $this->assertSame(5000, $budi['down']);
        $this->assertFalse(collect($r['ppp'])->firstWhere('name', 'ani')['online']);
        $this->assertSame(8000, $r['hotspot'][0]['down']); // (12000-2000)*8/10
        $this->assertSame(800, $r['hotspot'][0]['up']);
        $this->assertSame([2000.0, 12000.0], $map['hs:AA']);
    }

    public function test_ping_internet_dari_perangkat(): void
    {
        $this->assertEqualsWithDelta(12.345, RouterOsClient::parseMs('12ms345us'), 0.0001);
        $this->assertEqualsWithDelta(1005.0, RouterOsClient::parseMs('1s5ms'), 0.0001);
        $this->assertEqualsWithDelta(0.5, RouterOsClient::parseMs('500us'), 0.0001);

        $local = Server::create(['name' => 'L', 'type' => 'local', 'enabled' => true, 'is_public' => true]);
        $r = $this->report($local, ['ping' => ['target' => '8.8.8.8', 'avg' => null, 'loss' => 100]])->assertOk();
        $this->assertSame('8.8.8.8', $r->json('ping_target'));
        $issues = \App\Services\Health::server($local->fresh())['issues'];
        $this->assertContains('ping', array_column($issues, 'key'));

        // VPS: ping tidak dinilai & tidak ditampilkan
        $vps = Server::create(['name' => 'V', 'type' => 'vps', 'enabled' => true, 'is_public' => true]);
        $this->report($vps, ['ping' => ['target' => '8.8.8.8', 'avg' => 300, 'loss' => 100]])->assertOk();
        $this->assertNotContains('ping', array_column(\App\Services\Health::server($vps->fresh())['issues'], 'key'));
        $this->assertNull(\App\Services\Health::serverCard($vps->fresh())['ping']);

        $o = \App\Services\Health::overview(true);
        $this->assertSame(1, $o['summary']['ping_count']);
        $this->assertSame(1, $o['summary']['ping_down']);
    }
}
