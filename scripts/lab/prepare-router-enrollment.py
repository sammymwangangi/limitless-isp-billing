"""Create the private HTTPS enrollment bundle on the PC; never print secrets."""
from pathlib import Path
import json, secrets, subprocess, os

lab=Path('/mnt/c/Users/user/limitless-isp-billing/storage/app/private/radius-lab')
directory=lab/'router-enrollment'
directory.mkdir(mode=0o700, exist_ok=True)
settings=directory/'connection.json'
if settings.exists():
    print('Existing enrollment bundle retained. No credentials were rotated.')
    raise SystemExit(0)
config=json.loads((lab/'config.json').read_text())
password=secrets.token_hex(24)
import_password=secrets.token_hex(24)
passfile=directory/'import-password.txt'
passfile.write_text(import_password)
os.chmod(passfile, 0o600)
def run(*args):
    subprocess.run(args, check=True, capture_output=True)
run('openssl','req','-x509','-newkey','rsa:2048','-sha256','-days','365','-nodes',
    '-keyout',str(directory/'router.key'),'-out',str(directory/'router.crt'),
    '-subj','/CN=limitless-pc-miricho',
    '-addext','subjectAltName=IP:192.168.88.1',
    '-addext','extendedKeyUsage=serverAuth')
run('openssl','pkcs12','-export','-inkey',str(directory/'router.key'),'-in',str(directory/'router.crt'),
    '-out',str(directory/'limitless-pc-https.p12'),'-name','limitless-pc-https',
    '-passout','file:'+str(passfile))
windows='C:/Users/user/limitless-isp-billing/storage/app/private/radius-lab/router-enrollment'
settings.write_text(json.dumps({
    'source_ip':'192.168.88.1','https_port':8443,
    'api_username':'limitless-monitor','api_password':password,
    'radius_secret':config['radius_secret'],'certificate':windows+'/router.crt',
},indent=2))
script=f'''# Miricho PC lab: HTTPS read-only management. Import certificate file first.
# Does not change PPPoE, hotspot, WAN, DHCP, or subscriber passwords.
:if ([:len [/certificate find where common-name="limitless-pc-miricho"]] = 0) do={{
    /certificate import file-name=limitless-pc-https.p12 passphrase="{import_password}"
}}
/certificate set [find where common-name="limitless-pc-miricho"] name=limitless-pc-https trusted=yes
:if ([:len [/user group find where name="limitless-monitor"]] = 0) do={{
    /user group add name=limitless-monitor policy=read,rest-api
}}
/user group set [find where name="limitless-monitor"] policy=read,rest-api
:if ([:len [/user find where name="limitless-monitor"]] = 0) do={{
    /user add name=limitless-monitor group=limitless-monitor address=192.168.88.254/32 password="{password}"
}}
/user set [find where name="limitless-monitor"] group=limitless-monitor address=192.168.88.254/32 password="{password}"
/ip service set www-ssl disabled=no port=8443 certificate=limitless-pc-https address=192.168.88.254/32
:put "HTTPS monitoring configured. Run the connection test in the billing app."
'''
(directory/'connect-secure-router.rsc').write_text(script)
for path in directory.iterdir(): os.chmod(path, 0o600)
print('Private certificate, router import script and enrollment JSON prepared. Upload the .p12 and .rsc files through WinBox Files.')
