#!/usr/bin/env python3
"""NetMon agent - mengirim kesehatan server Ubuntu ke dashboard NetMon.

Hanya memakai pustaka standar Python 3. Konfigurasi dibaca dari
/etc/netmon-agent.conf (NETMON_URL=..., NETMON_TOKEN=...) atau variabel lingkungan.
Jalankan sekali untuk tes:  python3 netmon-agent.py --once
"""
import json
import os
import platform
import socket
import subprocess
import sys
import time
import urllib.request
import urllib.error

AGENT_VERSION = "1.1.0"
CONF_FILE = os.environ.get("NETMON_CONF", "/etc/netmon-agent.conf")
REAL_FS = {"ext2", "ext3", "ext4", "xfs", "btrfs", "zfs", "f2fs", "jfs", "reiserfs", "ntfs", "vfat", "exfat", "nfs", "nfs4", "cifs"}
SKIP_IF = ("lo", "veth", "docker", "br-", "virbr", "vnet", "tun", "tap", "cali", "flannel", "cni", "kube")


def load_conf():
    conf = {}
    if os.path.exists(CONF_FILE):
        with open(CONF_FILE) as f:
            for line in f:
                line = line.strip()
                if line and not line.startswith("#") and "=" in line:
                    k, v = line.split("=", 1)
                    conf[k.strip()] = v.strip().strip('"').strip("'")
    url = os.environ.get("NETMON_URL", conf.get("NETMON_URL", "")).rstrip("/")
    token = os.environ.get("NETMON_TOKEN", conf.get("NETMON_TOKEN", ""))
    if not url or not token:
        sys.exit("NETMON_URL dan NETMON_TOKEN belum diatur (lihat %s)" % CONF_FILE)
    return url, token


def read(path, default=""):
    try:
        with open(path) as f:
            return f.read()
    except OSError:
        return default


def cpu_times():
    parts = read("/proc/stat").splitlines()[0].split()[1:]
    vals = [int(x) for x in parts]
    idle = vals[3] + (vals[4] if len(vals) > 4 else 0)
    return sum(vals[:8]), idle


def net_bytes():
    rx = tx = 0
    for line in read("/proc/net/dev").splitlines()[2:]:
        name, data = line.split(":", 1)
        name = name.strip()
        if name.startswith(SKIP_IF):
            continue
        f = data.split()
        rx += int(f[0])
        tx += int(f[8])
    return rx, tx


DISK_RE = __import__("re").compile(r"^(sd[a-z]+|vd[a-z]+|xvd[a-z]+|hd[a-z]+|nvme\d+n\d+|mmcblk\d+)$")


def disk_bytes():
    """Total byte dibaca/ditulis semua disk fisik (tanpa partisi) dari /proc/diskstats."""
    r = w = 0
    for line in read("/proc/diskstats").splitlines():
        f = line.split()
        if len(f) > 9 and DISK_RE.match(f[2]):
            r += int(f[5]) * 512
            w += int(f[9]) * 512
    return r, w


def ip_addresses():
    out = []
    try:
        res = subprocess.run(["ip", "-o", "addr", "show", "scope", "global"], capture_output=True, text=True, timeout=5).stdout
        for line in res.splitlines():
            f = line.split()
            if len(f) > 3 and f[2] in ("inet", "inet6") and not f[1].startswith(SKIP_IF):
                out.append({"if": f[1], "addr": f[3].split("/")[0]})
    except Exception:
        pass
    return out[:10]


def meminfo():
    m = {}
    for line in read("/proc/meminfo").splitlines():
        k, v = line.split(":", 1)
        m[k] = int(v.split()[0]) * 1024
    total = m.get("MemTotal", 0)
    avail = m.get("MemAvailable", m.get("MemFree", 0) + m.get("Cached", 0) + m.get("Buffers", 0))
    return total, total - avail, m.get("SwapTotal", 0), m.get("SwapTotal", 0) - m.get("SwapFree", 0)


def disks():
    out, seen = [], set()
    for line in read("/proc/mounts").splitlines():
        dev, mnt, fs = line.split()[:3]
        mnt = mnt.replace("\\040", " ")
        if fs not in REAL_FS or dev in seen or mnt.startswith(("/snap", "/boot/efi", "/var/lib/docker")):
            continue
        try:
            st = os.statvfs(mnt)
        except OSError:
            continue
        total = st.f_blocks * st.f_frsize
        if total <= 0:
            continue
        seen.add(dev)
        used = (st.f_blocks - st.f_bfree) * st.f_frsize
        out.append({"mount": mnt, "fs": fs, "total": total, "used": used})
    return out


def temperature():
    best = None
    base = "/sys/class/thermal"
    if os.path.isdir(base):
        for z in os.listdir(base):
            t = read(os.path.join(base, z, "temp")).strip()
            if t.lstrip("-").isdigit():
                v = int(t) / 1000.0
                if 0 < v < 150 and (best is None or v > best):
                    best = v
    return round(best, 1) if best is not None else None


def os_name():
    for line in read("/etc/os-release").splitlines():
        if line.startswith("PRETTY_NAME="):
            return line.split("=", 1)[1].strip('"')
    return platform.system()


def cpu_model():
    for line in read("/proc/cpuinfo").splitlines():
        if line.startswith("model name"):
            return line.split(":", 1)[1].strip()
    return platform.machine()


def tcp_connections():
    n = 0
    for p in ("/proc/net/tcp", "/proc/net/tcp6"):
        for line in read(p).splitlines()[1:]:
            f = line.split()
            if len(f) > 3 and f[3] == "01":  # ESTABLISHED
                n += 1
    return n


def service_states(names):
    res = []
    for n in names:
        try:
            st = subprocess.run(["systemctl", "is-active", n], capture_output=True, text=True, timeout=5).stdout.strip() or "unknown"
        except Exception:
            st = "unknown"
        res.append({"name": n, "state": st})
    return res


def send(url, token, payload):
    req = urllib.request.Request(
        url + "/api/agent/report",
        data=json.dumps(payload).encode(),
        headers={"Content-Type": "application/json", "Authorization": "Bearer " + token,
                 "User-Agent": "netmon-agent/" + AGENT_VERSION},
        method="POST",
    )
    with urllib.request.urlopen(req, timeout=15) as r:
        return json.loads(r.read().decode() or "{}")


def main():
    url, token = load_conf()
    once = "--once" in sys.argv
    interval, services = 30, []
    prev_cpu = cpu_times()
    prev_net, prev_t = net_bytes(), time.time()
    prev_disk = disk_bytes()
    time.sleep(1)
    while True:
        try:
            cur_cpu = cpu_times()
            dt_total = cur_cpu[0] - prev_cpu[0]
            cpu = round(100.0 * (1 - (cur_cpu[1] - prev_cpu[1]) / dt_total), 1) if dt_total > 0 else 0.0
            prev_cpu = cur_cpu

            cur_net, now = net_bytes(), time.time()
            dt = now - prev_t
            net_rx = max(0, int((cur_net[0] - prev_net[0]) * 8 / dt)) if dt > 0 else 0
            net_tx = max(0, int((cur_net[1] - prev_net[1]) * 8 / dt)) if dt > 0 else 0
            prev_net, prev_t = cur_net, now
            cur_disk = disk_bytes()
            disk_r = max(0, int((cur_disk[0] - prev_disk[0]) / dt)) if dt > 0 else 0
            disk_w = max(0, int((cur_disk[1] - prev_disk[1]) / dt)) if dt > 0 else 0
            prev_disk = cur_disk

            mt, mu, st, su = meminfo()
            payload = {
                "agent_version": AGENT_VERSION,
                "hostname": socket.gethostname(),
                "os": os_name(),
                "kernel": platform.release(),
                "cpu_model": cpu_model(),
                "uptime": int(float(read("/proc/uptime", "0").split()[0])),
                "cpu": cpu,
                "cores": os.cpu_count() or 1,
                "load": [round(x, 2) for x in os.getloadavg()],
                "mem_total": mt, "mem_used": mu, "swap_total": st, "swap_used": su,
                "disks": disks(),
                "net_rx": net_rx, "net_tx": net_tx,
                "disk_read": disk_r, "disk_write": disk_w,
                "ips": ip_addresses(),
                "temp": temperature(),
                "procs": sum(1 for p in os.listdir("/proc") if p.isdigit()),
                "tcp_conn": tcp_connections(),
                "reboot_required": os.path.exists("/var/run/reboot-required"),
                "services": service_states(services),
            }
            reply = send(url, token, payload)
            interval = max(5, int(reply.get("interval", interval)))
            new_services = reply.get("services", [])
            if new_services != services:
                services = new_services
                if once:
                    payload["services"] = service_states(services)
                    send(url, token, payload)
            if once:
                print("OK - data terkirim ke", url)
                print(json.dumps(payload, indent=2))
                return
        except urllib.error.HTTPError as e:
            print("Gagal kirim: HTTP %s %s" % (e.code, e.read().decode(errors="ignore")[:200]), file=sys.stderr, flush=True)
            if once:
                sys.exit(1)
        except Exception as e:
            print("Gagal kirim:", e, file=sys.stderr, flush=True)
            if once:
                sys.exit(1)
        time.sleep(interval)


if __name__ == "__main__":
    main()
