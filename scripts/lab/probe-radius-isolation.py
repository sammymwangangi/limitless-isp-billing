"""Real UDP CHAP isolation + forged NAS accounting. Temporary client is always removed."""
from pathlib import Path
import json, subprocess

lab=Path('/mnt/c/Users/user/limitless-isp-billing/storage/app/private/radius-lab')
data=json.loads((lab/'isolation-probe.json').read_text())
clients=Path('/etc/freeradius/3.0/clients.conf')
original=clients.read_text()
source=(lab/'probe.py').read_text().split('\ncode, reply = chap(username, password)')[0]
source=source.replace("lab = pathlib.Path(__file__).resolve().parent", "lab = pathlib.Path("+repr(str(lab))+")")
source=source.replace('sock.settimeout(5)', 'sock.settimeout(3)\n        sock.bind((source_ip, 0))')
exec(compile(source, 'isolation-probe-functions', 'exec'))
source_ip='127.0.0.1'
secret_a=secret
try:
    clients.write_text(original + '\nclient isolation_probe {\n    ipaddr = 127.0.0.2\n    secret = '+data['secret_b']+'\n    shortname = '+data['namespace_b']+'\n    require_message_authenticator = yes\n}\n')
    result=subprocess.run(['freeradius','-XC'],capture_output=True)
    assert result.returncode == 0, 'Temporary-client configuration invalid'
    subprocess.run(['systemctl','restart','freeradius'],check=True,capture_output=True)
    assert chap(data['username'], data['password_a'])[0] == 2
    assert chap(data['username'], data['password_b'])[0] == 3
    assert chap(data['namespace_b']+':'+data['username'], data['password_b'])[0] == 3
    source_ip='127.0.0.2'
    secret=data['secret_b'].encode()
    assert chap(data['username'], data['password_b'])[0] == 2
    assert chap(data['username'], data['password_a'])[0] == 3
    # Both helpers deliberately send the physical router's NAS-IP-Address and
    # the same NAS-Identifier. Neither may influence tenant selection.
    for status in (1,3,2):
        packet=attr(1,data['username'])+number(40,status)+attr(44,data['session'])
        packet+=attr(4,ipaddress.ip_address('192.168.88.1').packed)+attr(32,'limitless-pc-lab')
        packet+=number(55,int(time.time()))+number(46,30)+number(42,1000)+number(43,2000)
        if status==2: packet+=number(49,1)
        assert request(4,packet,1813)[0] == 5
    # A secret from ISP A is unusable on ISP B's approved source address.
    secret=secret_a
    try:
        chap(data['username'], data['password_b'])
        raise AssertionError('A foreign client secret was accepted')
    except socket.timeout:
        pass
    print('PASS: same login authenticates separately for both ISPs; cross-password, namespace injection and foreign shared secret rejected; forged NAS accounting acknowledged for database verification.')
finally:
    clients.write_text(original)
    subprocess.run(['systemctl','restart','freeradius'],check=True,capture_output=True)
