# Custom portal: MikroTik lab

## Paid connection verified — 2026-09-21

The user confirmed that a portal purchase automatically connected the Redmi.
Database verification showed payment 3 completed for KES 1, Daraja callback
ResultCode 0, subscription 7 active, and the RADIUS provisioning marker present.
The package was `Lab payment test - KES 1` (package 3). MikroTik accounting
recorded NAS `192.168.88.1`, phone `192.168.90.200`, a Start and a one-minute
update with nonzero traffic counters. The lab queue had no pending or failed jobs.

This verifies portal purchase → real Daraja callback → queued provisioning →
automatic CHAP login → physical router accounting. Tenant credentials remain
configured for sandbox. The user reported an actual KES 1 payment during testing;
do not assume sandbox prompts cannot debit the handset. The public tunnel and
PC services must remain running. Expiry and reconnect enforcement are separate
remaining checks. The KES 1 package remains active for the lab.

## Current checkpoint

### Expiry test prepared — 2026-09-21

Reconnection correction: the user reached the plan page rather than reconnecting
through the old checkout session. Added a rate-limited existing-package login
with access username/password, checked against tenant credentials and a paid,
active, unexpired subscription before the CHAP handoff. An automated test covers
fresh-session reconnect, incorrect password and expired subscription rejection.
Lab access details are stored privately in `paid-access-login.txt`.

A second completed KES 1 purchase was found (payment 4, subscription 8). The
earlier test subscription 7 was restored, and the expiry test backup now targets
subscription 8 with no timer armed. Its newer entitlement was preserved when
updating the shared customer's RADIUS expiry. Confirm existing-package login on
the phone before restarting the five-minute test; no further payment is needed.

- Subscription `start_date` and `end_date` now preserve the time. The tenant
  migration was applied to Miricho; apply it to other tenants before deploying
  the updated model there. Historical dates cannot recover lost times automatically.
- Paid activation and new voucher redemption write an absolute `Expiration`
  check attribute. The lab FreeRADIUS authorize chain already runs `expiration`,
  which derives Session-Timeout and rejects expired logins.
- Real UDP CHAP probes verified epoch parsing, Access-Accept with 120 seconds,
  a reconnect after three seconds returning 117, and Access-Reject for a past
  deadline. Temporary probe accounts were removed.
- The existing lab subscription 7 was repaired to preserve its purchased day:
  expiry **2026-09-22 10:41:40 EAT**, reconstructed from `last_billing_date`.
  The original values are backed up privately. The worker was restarted.
- The five-minute physical test has **not started**. From the project directory:

  ```powershell
  php scripts/lab/test-subscription-expiry.php start
  ```

  This targets only the latest completed KES 1 lab purchase and prints the fixed
  deadline. Re-running start does not restart the timer. Log out and reconnect
  in the same Chrome browser that purchased the plan; its payment session allows
  reconnecting without paying again. At roughly two minutes, log out/reconnect
  again and verify remaining time decreased. At the printed deadline, verify
  disconnection and denial of re-entry. The portal should say Package expired.

  After the test, restore the purchased entitlement with:

  ```powershell
  php scripts/lab/test-subscription-expiry.php restore
  ```

  A new router login is needed for any changed Session-Timeout to take effect;
  writing a new SQL deadline does not update an already active router session.
  Physical disconnection/reconnection and Stop accounting remain pending.
  Expired paid status is reconciled when the owning browser polls the portal;
  unattended dashboard status reconciliation still needs a scheduled job.

- Stock MikroTik login, RADIUS authentication/accounting, browser logout, captive
  redirect and voucher re-login are confirmed by the user.
- Tenant: Miricho ISP. Dedicated portal:
  `http://miricho.limitless-isp-billing.test:8080/portal`.
- `scripts/lab/start-portal.ps1` starts a separate Windows PHP development server
  on `192.168.88.254:8080`. It allows only the Miricho host and subscriber/asset
  paths. Debug output is disabled for this listener. The desktop server is unchanged.
- Voucher redemption now prepares a browser-owned login grant, obtains a fresh
  router challenge, and sends a CHAP digest to the configured router login URL.
  It never trusts a browser-supplied login destination or sends the cleartext
  password in the router form. Grants expire after 15 minutes and are tenant scoped.
- Payment polling waits for the queued activation's provisioning marker and actual
  RADIUS credentials/bandwidth replies before offering the same connection flow.
- The user confirmed the Miricho portal, package list and voucher section open
  on the phone while logged out, and saved the router access rules. Pre-login
  reachability is verified. On 2026-09-20 the user installed the replacement
  login page, preserving the original as `hotspot/login-original.html`, and
  confirmed both the redirect to Miricho and automatic login after redeeming
  the unused voucher with device identifier `Redmi-lab` on the physical phone.
  The custom voucher-to-Wi-Fi flow is now verified on the MikroTik.
- Daraja **sandbox** credentials are saved; the user confirmed Test connection
  succeeded on 2026-09-21. The lab processes now use a dedicated database queue
  (`limitless-sandbox`) on the central MySQL connection. A harmless queued closure
  was executed with tenant `miricho`, confirming worker and tenant restoration.
- A Cloudflare Quick Tunnel serves only a health endpoint and a private-path
  callback for registered Miricho sandbox transactions. Public health returned
  ready; unknown transactions, admin routes and the ordinary callback path
  returned 404. The real Daraja callback/purchase test is still pending.
- Missing SMS configuration no longer throws out an otherwise successful
  activation job. No payment or SMS was sent during these infrastructure checks.

## 1. Allow the test phone to reach the portal

Start the portal in normal PowerShell after any PC restart:

```powershell
& "C:\Users\user\limitless-isp-billing\scripts\lab\start-portal.ps1"
```

Run this once in **Administrator PowerShell** (requires Windows elevation):

```powershell
& "C:\Users\user\limitless-isp-billing\scripts\lab\enable-portal-firewall.ps1"
```

On the MikroTik, enter Safe Mode and paste the contents of
`scripts/lab/portal-network.rsc`. This adds:

- One DNS name pointing to the PC.
- A Hotspot walled-garden exception for TCP 8080 to the PC.
- One forward-rule exception ahead of the existing private-LAN drop, restricted
  to the test Wi-Fi subnet and the PC's portal port.

The script can be repeated without duplicating its rules. Existing conflicting
DNS entries should be inspected; it deliberately does not overwrite them.

On the phone, connected to `limitless-test`, log out and open the full portal URL.
Confirm it displays **Miricho ISP**, packages, and **Have a prepaid voucher?**
while ordinary internet remains behind login. Release Safe Mode after this works.
Do not change the router login page until this reachability check passes.

## 2. Install the small router redirect page

In WebFig/WinBox Files, first download `hotspot/login.html` as a backup to the PC.
Upload `scripts/lab/hotspot/login.html` into the router's **hotspot** directory,
replacing only `hotspot/login.html`. Verify the actual path in Files; dropping it
in the root will not replace the login page. Keep `status.html`, `logout.html`,
`alogin.html`, `md5.js` and the other standard files.

If `hotspot/flogin.html` exists, back it up too and replace it with the same new
page (under the name `flogin.html`) so router login errors return to the portal.
RouterOS otherwise falls back to `login.html` for errors.

The template uses the existing HTTP-CHAP setting. It transports the router's
octal-escaped challenge bytes as hex to the application. The destination router
IP and portal host are fixed for this lab. This is a private HTTP lab setup;
production requires a real domain and TLS design.

## 3. Redeem the unused test voucher

An unused voucher was prepared by `php scripts/lab/prepare-portal.php`.
Open its details locally in `storage/app/private/radius-lab/portal-test-voucher.txt`.
This is separate from the earlier, already-redeemed stock-router test voucher.

1. Keep FreeRADIUS and the portal running, and turn phone mobile data off.
2. Log out, then visit `http://neverssl.com` to trigger the portal.
3. Open **Have a prepaid voucher?**, enter the unused code and `Redmi-lab` as the
   device identifier, and redeem it.
4. Expect **Connecting to Wi-Fi**, followed by the MikroTik status page.
5. Confirm external websites load and the router lists an active RADIUS session.
6. Log out and verify internet requires login again. Revisiting the portal does
   not automatically re-authenticate: an explicit **Connect to Wi-Fi** link is
   available to the same browser during the short grant lifetime.

Verify Start/Interim/Stop accounting separately. Application tests and a wired
browser preview are not proof of physical Hotspot login.

## 4. Daraja sandbox follow-up

Sandbox credentials have been entered privately in the existing Miricho admin
**Payment Method** page and select **Sandbox**. Required values are Consumer
Key, Consumer Secret, Business Shortcode, and Passkey. Never paste them into chat.

The dedicated portal and callback processes load `payment-environment.php`, which
selects the database queue and reads the current HTTPS callback URL from ignored
`storage/app/private/radius-lab/payment-runtime.json`. The desktop application's
`.env` is unchanged; initiate this test from the phone's port-8080 portal.

After restarting the PC, run these scripts in normal PowerShell:

```powershell
& scripts/lab/start-radius.ps1
& scripts/lab/start-payment-worker.ps1
& scripts/lab/start-sandbox-callback.ps1
& scripts/lab/start-portal.ps1
```

The callback script starts a loopback-only PHP listener on 8090 and a hidden
Cloudflare tunnel. A newly started tunnel has a new hostname; the script writes
the new callback URL for subsequent portal requests. Keep it running until
Daraja responds. Do not change the URL while a payment is pending.

The `cloudflared.exe` binary is stored privately, downloaded from the official
Cloudflare GitHub release and checked against its published SHA-256 digest.
The initial version is 2026.9.1. Public exposure is restricted by
`callback-server.php`; only registered Miricho transactions are accepted while
the tenant remains in sandbox mode and the app remains local. The complete
callback URL is private, and is not included in the documentation or chat.

`php scripts/lab/probe-payment-queue.php` dispatches a harmless tenant-aware job;
its completion is written to private `queue-probe-result.json`. It does not
create a purchase, activate an account or send an SMS.

The automated payment tests mock gateway responses; a real sandbox callback has
not yet been exercised. Treat that as a separate test gate.

## Rollback

Restore the downloaded original router login page (and `flogin.html` if changed).
Remove only rules named by these comments:

```routeros
/ip firewall filter remove [find where comment="Limitless lab portal access"]
/ip hotspot walled-garden ip remove [find where comment="Limitless lab portal pre-login"]
/ip dns static remove [find where comment="Limitless lab portal DNS"]
```

In Administrator PowerShell, remove the named Windows rule:

```powershell
Remove-NetFirewallRule -Name Limitless-Lab-Portal-TCP
```

Stop only the PHP process whose command line contains
`scripts\lab\portal-server.php` (verify before stopping; PIDs can be reused).
The existing desktop server, RADIUS rules, and Hotspot configuration are separate.

## Reference

[MikroTik Hotspot customisation](https://manual.mikrotik.com/docs/authentication-authorization-accounting/hotspot-captive-portal/hotspot-customisation/)
documents external login pages, CHAP challenges, and the standard page fallback.
