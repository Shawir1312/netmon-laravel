#!/usr/bin/env bash
# Installer agent NetMon untuk Ubuntu/Debian. Dijalankan dengan:
#   curl -fsSL "<URL>/agent/install.sh?token=<TOKEN>" | sudo bash
set -euo pipefail
NETMON_URL="__NETMON_URL__"
NETMON_TOKEN="__NETMON_TOKEN__"

if [ "$(id -u)" -ne 0 ]; then echo "Jalankan dengan sudo/root"; exit 1; fi
if ! command -v python3 >/dev/null 2>&1; then
  echo "[*] Memasang python3..."; apt-get update -qq && apt-get install -y -qq python3
fi

echo "[*] Mengunduh agent..."
mkdir -p /opt/netmon-agent
curl -fsSL "$NETMON_URL/agent/netmon-agent.py" -o /opt/netmon-agent/netmon-agent.py
chmod 755 /opt/netmon-agent/netmon-agent.py

cat > /etc/netmon-agent.conf <<CONF
NETMON_URL=$NETMON_URL
NETMON_TOKEN=$NETMON_TOKEN
CONF
chmod 600 /etc/netmon-agent.conf

cat > /etc/systemd/system/netmon-agent.service <<'UNIT'
[Unit]
Description=NetMon monitoring agent
After=network-online.target
Wants=network-online.target

[Service]
ExecStart=/usr/bin/python3 /opt/netmon-agent/netmon-agent.py
Restart=always
RestartSec=10
Nice=10

[Install]
WantedBy=multi-user.target
UNIT

echo "[*] Tes koneksi ke dashboard..."
python3 /opt/netmon-agent/netmon-agent.py --once >/dev/null && echo "    OK"

systemctl daemon-reload
systemctl enable --now netmon-agent.service
systemctl restart netmon-agent.service
echo "[✓] Agent NetMon terpasang & berjalan. Cek: systemctl status netmon-agent"
