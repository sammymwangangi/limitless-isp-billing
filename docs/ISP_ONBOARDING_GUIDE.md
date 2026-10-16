# ISP Onboarding Guide — fastnetbilling.co.ke

How an ISP goes from sign-up to billing live customers on the hosted platform. Each step
says **who** acts:

- **ISP**: the ISP's admin, working in their dashboard or on their MikroTik.
- **Operator**: the FastNet platform team, working on the server.

Typical time is one to two days, mostly spent waiting on the router step.

```
1. Sign up ─► 2. Dashboard basics ─► 3. Connect router ─► 4. Enable PPPoE / Hotspot
                                          (ISP + Operator)
      ─► 5. Package + test customer ─► 6. Acceptance tests ─► 7. Go live
```

---

## Before you start (ISP)

Have these ready:

| Need | Why |
|------|-----|
| MikroTik router on RouterOS 7.x, with WinBox or SSH admin access | It authenticates your customers against our RADIUS server |
| A **static public IPv4** on the router's internet connection | Our RADIUS server only accepts requests from the approved address. A dynamic IP or CGNAT will not work. Ask your upstream provider for a static IP. |
| M-Pesa Daraja credentials for **your own** Paybill/Till: consumer key, consumer secret, shortcode, passkey | Customer payments go straight to your account |
| SMS sender account (MobileSync), optional | Payment and expiry notifications |
| Your logo (PNG/SVG) | Branding on the dashboard and customer portal |
| One test device and test SIM | For the acceptance tests in step 6 |

---

## 1. Sign up (ISP, about 5 min)

1. Open **https://fastnetbilling.co.ke/register**.
2. Enter your ISP name, a **workspace name** (your subdomain, e.g. `fastwifi`), email and password.
   - The workspace name is permanent and becomes `https://fastwifi.fastnetbilling.co.ke`.
   - Reserved names such as `www`, `admin`, `api` and `billing` are rejected.
3. You land on **Getting started** in your dashboard. Your 14-day trial starts now.

> Operator: nothing to do. Signup creates the ISP's database (`isp_<slug>`), and the HTTPS
> certificate for the subdomain is issued on the first visit. Check the new ISP under
> **/platform → Tenants**.

---

## 2. Dashboard basics (ISP, about 20 min)

The dashboard checklist ticks these off automatically.

| Step | Where | Notes |
|------|-------|-------|
| Name & logo | Settings → Profile & Branding | Shown on your customer portal |
| M-Pesa | Settings → Payment Method | Save all four Daraja values, then **Verify connection**. A passing check only proves API access; the real proof is the test purchase in step 6. |
| SMS (optional) | Settings → SMS Preferences | Sender ID must be approved by your SMS provider |

---

## 3. Connect your router (ISP + Operator, 1 day)

The router does two jobs:
- It sends customer logins to our **RADIUS** server (UDP 1812/1813).
- It lets the platform **monitor** it over HTTPS, so the dashboard can show status and test the connection.

### 3a. Register the router (ISP)

1. **Network Management → Routers → Create**: name it and choose services (PPPoE, Hotspot or both). Save.
2. In the router list, turn on the **Registration reference** column and copy the reference.
3. Send support:
   - the registration reference;
   - the router's **static public IP**;
   - the router model and RouterOS version.

### 3b. Prepare the enrollment (Operator)

Generate the router's credentials and certificate on the server. Never send these over chat.
Use a secure channel such as an encrypted email attachment or a password manager share.

```bash
SLUG=fastwifi                      # ISP workspace
REF=<registration reference>       # from the ISP
PUBLIC_IP=<router static IP>       # from the ISP
DIR=/root/enrollment/$SLUG && mkdir -p -m 700 $DIR && cd $DIR

openssl rand -hex 24 > radius-secret.txt
openssl rand -hex 24 > api-password.txt
openssl rand -hex 24 > p12-password.txt
openssl req -x509 -newkey rsa:2048 -sha256 -days 825 -nodes \
  -keyout router.key -out router.crt -subj "/CN=fastnet-$SLUG" \
  -addext "subjectAltName=IP:$PUBLIC_IP" -addext "extendedKeyUsage=serverAuth"
openssl pkcs12 -export -inkey router.key -in router.crt -name fastnet-https \
  -out router.p12 -passout file:p12-password.txt

cat > connection.json <<EOF
{
  "source_ip": "$PUBLIC_IP",
  "https_port": 8443,
  "api_username": "fastnet-monitor",
  "api_password": "$(cat api-password.txt)",
  "radius_secret": "$(cat radius-secret.txt)",
  "certificate": "/var/www/html/storage/app/private/enrollment/$SLUG/router.crt"
}
EOF
chmod 600 *
```

Fill in the router script below with the `PUBLIC_IP`, secrets and `SERVER_IP`, then send the
ISP the `router.p12` file and the filled script. `SERVER_IP` is the platform's public IP
(`162.35.118.136`), which is also the RADIUS server.

```routeros
# FastNet hosted billing: run on the ISP's MikroTik after uploading router.p12 via WinBox Files.
# Does not change WAN, DHCP or existing customer configuration.

# 1. HTTPS monitoring, reachable only from the platform
/certificate import file-name=router.p12 passphrase="<p12-password>"
/certificate set [find where common-name="fastnet-<slug>"] name=fastnet-https
/user group add name=fastnet-monitor policy=read,rest-api
/user add name=fastnet-monitor group=fastnet-monitor address=<SERVER_IP>/32 password="<api-password>"
/ip service set www-ssl disabled=no port=8443 certificate=fastnet-https address=<SERVER_IP>/32
/ip firewall filter add chain=input protocol=tcp dst-port=8443 src-address=<SERVER_IP> action=accept \
    comment="FastNet monitoring" place-before=0

# 2. RADIUS: authenticate customers against the platform
/radius add service=ppp,hotspot address=<SERVER_IP> secret="<radius-secret>" \
    authentication-port=1812 accounting-port=1813 timeout=3000ms comment="FastNet billing"
:put "FastNet connection configured. Run 'Test connection' in the billing dashboard."
```

### 3c. Approve and activate (Operator)

```bash
cd /var/www/fastnet-isp-billing
C=$(docker compose ps -q app)
docker exec $C mkdir -p /var/www/html/storage/app/private/enrollment/$SLUG
docker cp $DIR/router.crt     $C:/var/www/html/storage/app/private/enrollment/$SLUG/router.crt
docker cp $DIR/connection.json $C:/var/www/html/storage/app/private/enrollment/$SLUG/connection.json

docker compose exec app php artisan router:approve-connection $SLUG $REF \
  --config=/var/www/html/storage/app/private/enrollment/$SLUG/connection.json
docker compose exec app php artisan radius:sync-nas
docker compose restart freeradius

# Remove the credential-bearing JSON once approved (the app stores secrets encrypted).
docker exec $C rm /var/www/html/storage/app/private/enrollment/$SLUG/connection.json
```

### 3d. Verify (ISP)

1. Run the script on the router.
2. In the dashboard, open **Network Management → Routers** and click **Test connection**. It should report connected.
3. On the router, `/radius monitor [find comment="FastNet billing"] once` should show
   requests with no timeouts once a customer tries to log in.

> **Troubleshooting:** RADIUS timeouts usually mean one of three things:
> - The router's traffic leaves from a different public IP than the one approved.
>   Check with `/tool fetch url=https://ifconfig.me/ip output=user`.
> - An upstream firewall blocks UDP 1812/1813.
> - The secret doesn't match.
>
> Operator: run `docker compose logs -f freeradius` while the ISP retries. "Ignoring request
> from unknown client" means the source IP is wrong.

---

## 4. Enable PPPoE and/or Hotspot (ISP, about 30 min)

Use **Safe Mode** in WinBox and take a backup first. Customers log in with the plain
username and password shown in the dashboard. The platform scopes them to your ISP
automatically.

### PPPoE

```routeros
/ppp profile add name=fastnet local-address=<gateway IP> remote-address=<pool name> \
    dns-server=<DNS> use-encryption=no
/interface pppoe-server server add service-name=fastnet interface=<customer-facing interface> \
    default-profile=fastnet authentication=pap,chap,mschap2 disabled=no
/ppp aaa set use-radius=yes accounting=yes interim-update=5m
```

Remove any local `/ppp secret` entries for customers who are moving to the platform, so
RADIUS is the only source of truth.

### Hotspot

1. Create the hotspot on the customer-facing interface (`/ip hotspot setup`) if you
   don't already have one.
2. Turn on RADIUS:
   ```routeros
   /ip hotspot profile set [find name=<your profile>] use-radius=yes radius-accounting=yes \
       radius-interim-update=5m login-by=http-chap,http-pap
   ```
3. Let customers reach your portal before they log in:
   ```routeros
   /ip hotspot walled-garden add dst-host=<slug>.fastnetbilling.co.ke
   /ip hotspot walled-garden ip add dst-host=<slug>.fastnetbilling.co.ke action=accept
   ```
4. Install the portal redirect page. Copy `scripts/lab/hotspot/login.html` and set the form
   action to `https://<slug>.fastnetbilling.co.ke/portal`. Upload it to the router's hotspot
   directory as `login.html`, replacing the default.
5. Customise the portal look under **Settings → Captive Portal**.

---

## 5. Create a package and a test customer (ISP, about 10 min)

1. **Client Services → Packages → Create**: for example "Test 5 Mbps", 1 day, KES 10. Set the speed you want
   enforced.
2. **Client Services → Customers → Create**: a test customer with the package, using your own phone number.
3. For hotspot: a voucher (**Network Management → Hotspot Vouchers**) or a portal purchase also works as the test.

---

## 6. Acceptance tests (ISP, with Operator on call, about 1 hour)

Run these with the test customer before moving anyone else. The full table, with evidence
columns, is in [ISP_ONBOARDING_ACCEPTANCE_CHECKLIST.md](ISP_ONBOARDING_ACCEPTANCE_CHECKLIST.md).

| # | Test | Pass when |
|---|------|-----------|
| 1 | Pay with M-Pesa from the customer portal | STK prompt arrives, payment shows **completed**, money lands in **your** Paybill/Till |
| 2 | Connect with mobile data off | Device gets internet and opens new sites |
| 3 | Speed test | Throughput matches the package |
| 4 | Usage | The session appears with data usage under the customer |
| 5 | Reconnect | Disconnect and reconnect; the expiry time does **not** restart |
| 6 | Expiry | At expiry, internet stops and the account can't reconnect |
| 7 | Renewal | Pay again; access returns with a new expiry and exactly one new charge |
| 8 | Router restart | Reboot the MikroTik; fresh logins work afterwards |

If a test fails, stop and contact support with the test number and the time it happened.

---

## 7. Go live (ISP)

1. Switch M-Pesa from sandbox to live credentials (if you tested in sandbox) and repeat test 1.
2. Import or add customers in batches. Start with a few friendly customers for a day.
3. Remove old local PPPoE secrets and hotspot users from the router as each batch moves.
4. Before the 14-day trial ends, agree your platform plan with FastNet. Your platform
   subscription is separate from the payments your customers make to you.

---

## Operator checklist per ISP

- [ ] Tenant appears in /platform and the subdomain loads over HTTPS
- [ ] Static public IP confirmed (not CGNAT)
- [ ] Enrollment bundle generated and sent over a secure channel
- [ ] `router:approve-connection` succeeded
- [ ] `radius:sync-nas` run and FreeRADIUS restarted
- [ ] Test connection passes in the ISP dashboard
- [ ] Acceptance tests 1–8 passed and evidence kept
- [ ] Enrollment files in `/root/enrollment/<slug>` archived or deleted
