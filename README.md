# NetMon — Monitoring Server Ubuntu & MikroTik Cabang (Laravel)

Aplikasi Laravel untuk memantau:

- **Server Ubuntu lokal & VPS** — CPU, RAM, swap, disk per partisi, load, suhu, trafik jaringan, uptime,
  status service systemd (nginx, mysql, dll.), tanda "perlu reboot". Data dikirim oleh **agent** kecil (Python bawaan Ubuntu).
- **MikroTik cabang** — CPU, RAM, storage, suhu/tegangan, uptime, status & trafik semua interface, link WAN,
  jumlah PPP aktif / Hotspot / DHCP lease, plus **daftar user PPPoE** (online/offline, profile, IP, caller ID,
  kecepatan per user, terakhir keluar) dan **user Hotspot aktif** (IP, MAC, uptime, kecepatan, total byte) di halaman detail admin.
- **Ping internet dari tiap perangkat**: MikroTik dan server lokal masing-masing melakukan ping ke alamat di Pengaturan
  (default 8.8.8.8), bukan dari VPS dashboard. User API MikroTik butuh policy `test`
  (`/user group set monitor policy=read,api,test`). Diagnosa: `php artisan netmon:ping-test`. Dipolling dari dashboard lewat **RouterOS API** (8728 / API-SSL 8729), v6 & v7.

## Menu

| Halaman | Login | Isi |
|---|---|---|
| `/` **Monitor Publik** | ❌ tanpa login | Ringkasan status, kartu Server Lokal / VPS / MikroTik, sparkline CPU, log kejadian, auto-refresh, tombol layar penuh (cocok untuk TV NOC). IP tidak ditampilkan. |
| `/admin` Dashboard | ✅ | Semua perangkat + peringatan scheduler |
| `/admin/servers` | ✅ | Tambah/edit/hapus server, perintah instal agent 1 baris, token, grafik CPU/RAM/trafik |
| `/admin/mikrotiks` | ✅ | Tambah/edit/hapus router, **Tes Koneksi**, Poll sekarang, tabel interface, grafik |
| `/admin/netmon` | ✅ | **Net Monitor**: grafik trafik per interface MikroTik (now/avg/peak RX-TX), rentang Live (langsung dari router tiap 3 dtk) / 1 jam / 6 jam / 24 jam / 7 hari / 30 hari |
| `/admin/events` | ✅ | Log DOWN / UP / PERINGATAN / NORMAL |
| `/admin/settings` | ✅ | Judul, interval polling/agent, batas offline, ambang CPU/RAM/Disk/Suhu, lama riwayat, Telegram |
| `/admin/account` | ✅ | Ganti username/password, tambah/hapus admin |

## Instalasi cepat di aaPanel / BT Panel

1. aaPanel → Website → Add site `mon.snetwifi.com` (PHP 8.3).
2. Login SSH sebagai root:
   ```bash
   git clone https://github.com/Shawir1312/netmon-laravel.git /root/netmon-laravel
   bash /root/netmon-laravel/deploy/install-aapanel.sh /www/wwwroot/mon.snetwifi.com https://mon.snetwifi.com
   ```
3. Ikuti instruksi di akhir script (Running directory `/public`, matikan open_basedir, URL rewrite `laravel5`, SSL).

Update versi baru: `cd /root/netmon-laravel && git pull && bash deploy/install-aapanel.sh /www/wwwroot/mon.snetwifi.com https://mon.snetwifi.com`

## Instalasi manual (Ubuntu 22.04/24.04)

```bash
sudo apt install -y nginx php8.3-fpm php8.3-cli php8.3-sqlite3 php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip unzip composer
sudo cp -r netmon /var/www/netmon && cd /var/www/netmon
composer install --no-dev --optimize-autoloader
cp .env.example .env && php artisan key:generate
```

Edit `.env`:

```
APP_NAME=NetMon
APP_ENV=production
APP_DEBUG=false
APP_URL=http://monitor.domainanda.com
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

# SQLite (default, paling simpel) — atau MySQL:
DB_CONNECTION=sqlite
# DB_CONNECTION=mysql
# DB_DATABASE=netmon
# DB_USERNAME=netmon
# DB_PASSWORD=...
```

```bash
touch database/database.sqlite          # jika SQLite
php artisan migrate --seed --force      # membuat admin awal: admin / admin123
php artisan config:cache && php artisan route:cache && php artisan view:cache
sudo chown -R www-data:www-data storage bootstrap/cache database
sudo cp deploy/nginx-netmon.conf /etc/nginx/sites-available/netmon
sudo ln -s /etc/nginx/sites-available/netmon /etc/nginx/sites-enabled/ && sudo nginx -t && sudo systemctl reload nginx
```

**Wajib — scheduler** (polling MikroTik, deteksi server offline, notifikasi, pembersihan riwayat):

```bash
sudo crontab -u www-data -e
# tambahkan:
* * * * * cd /var/www/netmon && php artisan schedule:run >> /dev/null 2>&1
```

Scheduler menjalankan `netmon:poll --duration=55` tiap menit, sehingga interval polling < 60 detik tetap berjalan.
Alternatif: `deploy/netmon-poller.service` (systemd, `netmon:poll --loop`).

Login ke `/login` dengan **admin / admin123**, lalu **segera ganti password** di menu Akun Admin.
Reset password dari terminal: `php artisan netmon:admin admin --password=PasswordBaru`.

## Menambah server Ubuntu (lokal / VPS)

1. Admin → Server Ubuntu → **Tambah Server** (pilih jenis Lokal/VPS, isi service yang mau dipantau).
2. Salin perintah yang muncul dan jalankan di server tersebut:
   ```bash
   curl -fsSL "http://monitor.domainanda.com/agent/install.sh?token=TOKEN" | sudo bash
   ```
   Agent terpasang sebagai service `netmon-agent` (systemd), mengirim data tiap 30 detik (diatur di Pengaturan).
3. Server harus bisa mengakses URL dashboard (server lokal → VPS dashboard via internet, atau sebaliknya lewat VPN).

## Menambah MikroTik cabang

Di setiap router (Terminal), buat user read-only & aktifkan API:

```
/user group add name=monitor policy=read,api,!write,!policy,!sensitive,!ftp,!reboot,!test,!winbox,!web,!sniff,!romon,!password
/user add name=netmon group=monitor password=PasswordKuat123
/ip service set api disabled=no port=8728 address=IP_DASHBOARD/32
```

Lalu Admin → MikroTik Cabang → **Tambah**, klik **Tes Koneksi**, pilih interface WAN, simpan.
Router cabang di belakang NAT/IP dinamis: hubungkan lewat VPN (WireGuard/SSTP/L2TP) ke dashboard, atau port-forward + DDNS.
Password router disimpan **terenkripsi** dengan `APP_KEY` (jangan ganti APP_KEY setelah data diisi).

## Update aplikasi

```bash
cd /root/netmon-laravel && git pull
bash deploy/install-aapanel.sh /www/wwwroot/mon.snetwifi.com https://mon.snetwifi.com
```

Agent v1.1 menambah **Disk I/O** dan **IP address**; v1.2 menambah **spesifikasi hardware**
(model prosesor, core/thread, frekuensi, cache, detail RAM, disk fisik, virtualisasi); v1.3 menambah
**ping ke internet** (default 8.8.8.8, atur di Pengaturan → Cek Internet). Untuk server yang sudah terpasang agent lama,
jalankan ulang perintah instalasi agent (Admin → Server → detail → "Perintah instalasi / update agent").

## Notifikasi Telegram

Pengaturan → isi Bot Token (@BotFather) & Chat ID → **Kirim pesan tes**. Notifikasi dikirim saat perangkat DOWN, UP kembali,
melewati ambang (CPU/RAM/Disk/Suhu/service mati/WAN down), dan saat kembali normal.

## Perintah artisan

| Perintah | Fungsi |
|---|---|
| `php artisan netmon:poll` | Polling sekali semua MikroTik + cek alert |
| `php artisan netmon:poll --loop` | Polling terus (untuk systemd) |
| `php artisan netmon:prune` | Hapus riwayat lebih lama dari pengaturan |
| `php artisan netmon:admin USER --password=...` | Buat admin / reset password |

## Struktur kode

```
app/Services/RouterOsClient.php   Klien RouterOS API (PHP murni, tanpa library)
app/Services/MikrotikPoller.php   Ambil data router, hitung bps, simpan riwayat
app/Services/Health.php           Penilaian status (online/peringatan/offline) & data kartu
app/Services/AlertManager.php     Deteksi perubahan status → log kejadian + Telegram
app/Http/Controllers/AgentController.php        API agent + script instalasi
app/Http/Controllers/PublicMonitorController.php Monitor publik
app/Http/Controllers/Admin/*      Panel admin
resources/agent/                  Agent Python + install.sh
public/assets/netmon.{css,js}     Tampilan, tema light/dark, renderer dashboard
public/assets/vendor/chart.umd.min.js  Chart.js 4 (MIT) — dimuat lokal, tanpa CDN
resources/icons/                  Ikon Lucide (ISC)
```

Uji: `php artisan test`
