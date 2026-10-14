"""Run as WSL root after migrate-radius-isolation.php. No secrets are printed."""
from pathlib import Path
import json, re, subprocess, shutil, datetime

root = Path('/etc/freeradius/3.0')
lab = Path('/mnt/c/Users/user/limitless-isp-billing/storage/app/private/radius-lab')
namespace = json.loads((lab / 'isolation-namespace.json').read_text())['namespace']
assert re.fullmatch(r'isp_[0-9a-f]{32}', namespace)
queries = root / 'mods-config/sql/main/mysql/queries.conf'
clients = root / 'clients.conf'
site = root / 'sites-available/limitless-lab'
backup = Path('/root/limitless-isolation-backup-' + datetime.datetime.now().strftime('%Y%m%d%H%M%S'))
backup.mkdir(mode=0o700)
for name, path in [('queries', queries), ('clients', clients), ('site', site)]:
    shutil.copy2(path, backup / name)
try:
    s = queries.read_text()
    s, count = re.subn(r'^sql_user_name\s*=.*$', 'sql_user_name = "%{client:shortname}:%{User-Name}"', s, flags=re.M)
    assert count == 1
    queries.write_text(s)
    s = clients.read_text()
    for client in ['localhost', 'limitless_mikrotik']:
        pattern = r'(client ' + client + r'\s*\{)([^}]*)(\})'
        def update(m):
            body = re.sub(r'^\s*shortname\s*=.*$', '', m[2], flags=re.M)
            return m[1] + '\n    shortname = ' + namespace + '\n' + body + m[3]
        s, count = re.subn(pattern, update, s)
        assert count == 1
    clients.write_text(s)
    s = site.read_text()
    # Accounting must use the authenticated client source, never a claimed NAS-IP-Address.
    marker = 'preacct {'
    if 'NAS-IP-Address :=' not in s:
        s = s.replace(marker, marker + '\n        update request {\n            NAS-IP-Address := "%{Packet-Src-IP-Address}"\n        }')
    site.write_text(s)
    result = subprocess.run(['freeradius', '-XC'], capture_output=True, text=True)
    (backup / 'validation.log').write_text(result.stdout + result.stderr)
    if result.returncode:
        raise RuntimeError('FreeRADIUS validation failed; details are in the root-only backup.')
    subprocess.run(['systemctl', 'restart', 'freeradius'], check=True, capture_output=True)
    print('Trusted-client namespace enabled; accounting source pinned; configuration validated; RADIUS running.')
except Exception:
    for name, path in [('queries', queries), ('clients', clients), ('site', site)]:
        shutil.copy2(backup / name, path)
    raise
