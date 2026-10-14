# MikroTik RB941-2nD test setup

## Status

Updated on 2026-09-19. An application-provisioned voucher successfully logged
in through the physical MikroTik and the phone could browse. FreeRADIUS saved
real phone accounting Start, periodic byte updates, and Stop records in MySQL.
Authentication and accounting also worked after restarting the PC following a
blackout. The user subsequently confirmed browser logout, captive redirection,
and voucher login all succeeded on the Redmi 15 in Chrome. Both hostname logout
and IP-based status now open; the exact phone setting responsible was not isolated.

The custom subscriber portal and CHAP handoff are now implemented for the lab.
See [the portal test steps](LAB_PORTAL_TEST.md). On 2026-09-20 the user confirmed
the custom portal redirect and automatic voucher login on the physical phone.
On 2026-09-21 the Daraja sandbox-configured portal purchase was also verified:
KES 1 payment completed with callback ResultCode 0, queued RADIUS provisioning,
automatic phone login, and actual MikroTik Start/Interim accounting. See the
portal test document for the runtime setup and evidence.

### Confirmed router configuration

- RB941-2nD, RouterOS 7.20.8, SMIPS; matching `routeros`, `wireless`, and
  `hotspot` packages installed. Since 7.20, SMIPS needs the separate Hotspot
  package. Enabling device-mode alone does not install it.
- Device mode remains `home`, with `hotspot=yes` physically confirmed.
- Safaricom uplink: ether1, `192.168.8.13/24`, gateway `192.168.8.1`.
- Wired management: `bridge`, router `192.168.88.1`, PC `192.168.88.254`.
- Test Wi-Fi: wlan1 on `bridge-hotspot`, router `192.168.90.1/24`, DHCP range
  `192.168.90.10-192.168.90.200`. The user calls the SSID `limitless-test`.
- Hotspot server `limitless-hotspot`, profile `limitless-hotspot-profile`,
  login URL `http://login.limitless.test/login`, HTTP-CHAP.
- Local account `labtest` successfully logged in at `192.168.90.200` with
  a 30-minute session. Safe Mode was released to retain the configuration.
- Guest DNS/DHCP are allowed; the existing guest forward rule blocks access
  to `192.168.0.0/16`. Guest traffic is excluded from the FastTrack rule.
- Do not use `https-redirect`: RouterOS removed this option in 7.5, although
  an older documentation page still lists it.
- The router's RADIUS entry targets `192.168.88.254` and the Hotspot profile
  now has `use-radius=yes`, `radius-accounting=yes`. Setting these individually
  succeeded after the combined command stalled and left RADIUS disabled.
- The real voucher login was accepted at `2026-09-19 11:39:18` (database
  timestamp). Accounting session `80000001` started at `11:39:23`, with NAS
  `192.168.88.1` and phone `192.168.90.200`. Initial byte counters were zero.
- The reported RADIUS monitor baseline was requests=12, accepts=2, timeouts=10,
  rejects=0, resends=0, bad-replies=0. Successful login proves connectivity at
  that moment; it does not explain or clear earlier timeouts. Check for increases
  during a fresh login and the next accounting update.
- One-minute accounting is now verified: session `80100002` started at
  `2026-09-19 19:56:13` and updated at `19:57:14` with 60 seconds elapsed,
  608,490 input bytes and 9,583,763 output bytes. Prior real phone sessions
  `80000001`, `80000002`, and `80000003` have accounting Stop timestamps.
- After the blackout, the PC retained `192.168.88.254`. Running
  `scripts/lab/start-radius.ps1` restored FreeRADIUS. A subsequent physical
  router login was recorded as Access-Accept at `2026-09-19 19:56:07`.
  The latest router counters were requests=16, accepts=3, timeouts=13,
  resends=6, rejects=0, bad-replies=0, last-request-rtt=10ms. These accumulated
  counters alone do not identify when each earlier timeout occurred.
- The user reported ERR_NAME_NOT_RESOLVED for the hostname logout URL, then
  ERR_CONNECTION_CLOSED for the IP logout URL. Router DNS resolved the hostname
  correctly from the wired PC, and supplied Hotspot NAT/filter rules included
  the expected redirects and accepts. Browser protocol/phone settings remain
  unconfirmed at that checkpoint. This was later resolved: the user confirmed
  hostname logout, IP status, redirection to login, and successful login/browsing.

### PC setup completed

- Installed Ubuntu packages `freeradius`, `freeradius-mysql`, and
  `freeradius-utils` (3.2.8); FreeRADIUS listens on UDP 1812 and 1813.
- Created `C:\Users\user\.wslconfig` with mirrored networking and DNS tunneling.
  WSL was previously stopped and had no `.wslconfig`. Its default NAT network
  failed to initialize; mirrored mode now starts successfully.
- Imported Ubuntu FreeRADIUS's official MySQL schema into the existing, empty
  `radius` database. Created a dedicated database account with only SELECT,
  INSERT, UPDATE, and DELETE grants on `radius.*`.
- Updated only `RADIUS_USERNAME` and `RADIUS_PASSWORD` in the application's
  `.env`. The previous `.env` is backed up privately.
- FreeRADIUS uses MySQL on Windows via `127.0.0.1:3306`. The lab virtual server
  supports PAP/CHAP and SQL accounting. Clients are restricted to localhost
  and `192.168.88.1`, with Message-Authenticator required for authentication.
- Corrected package Mbps-to-bits/second conversion for voucher, subscription,
  and MAC-binding provisioning. Ten feature tests passed (33 assertions).
- Created a hidden, zero-price hardware test package and one redeemed voucher
  in **Miricho ISP**. No payment or SMS was sent. This tenant was the stated
  default while the optional tenant-selection question awaited a response.
- Real local UDP tests passed: CHAP accept, incorrect-password reject,
  unknown-account reject, correct 2 Mbps up / 5 Mbps down reply, and accounting
  Start/Interim/Stop. Laravel verified the stopped session and byte counters
  in `radacct`. These are synthetic local requests, not physical-router proof.

### Router-to-PC connection procedure

1. In **Administrator PowerShell**, run:

   ```powershell
   & "C:\Users\user\limitless-isp-billing\scripts\lab\enable-radius-firewall.ps1"
   ```

   It allows only UDP 1812/1813 from `192.168.88.1` to `192.168.88.254` in
   Windows and the WSL Hyper-V firewall. Administrator privileges are required;
   the agent's current shell is not elevated. Both named rules were subsequently
   verified enabled with action Allow, and a real router login succeeded.

2. Open `storage/app/private/radius-lab/connect-mikrotik.rsc` locally. It contains
   the generated shared secret: keep it private. Enter Safe Mode in MikroTik's
   terminal and paste its commands. They reserve the PC's current DHCP lease,
   register the PC as the RADIUS server with source address `192.168.88.1`, and
   enable Hotspot RADIUS authentication plus one-minute accounting updates.

3. Open `storage/app/private/radius-lab/test-login.txt` for the application
   voucher username/password. Log out the phone's existing `labtest` session at
   `http://login.limitless.test/logout` and log in with the voucher credentials.
   Keep mobile data off. Do not redeem the voucher again; it is already redeemed.

4. Verify the voucher appears in `/ip hotspot active print`, websites load,
   and `/radius monitor [find where comment="Limitless PC lab"] once` shows
   an accept. Release Safe Mode with Ctrl+X after success. Verify the physical
   phone's accounting row in `radacct`, distinct from `lab-probe-*` test rows.

Use `/radius monitor ... once` for diagnostics. On this router `/radius print`
includes the shared secret, so do not request or share its output.

After restarting Windows, start the service with:

```powershell
& "C:\Users\user\limitless-isp-billing\scripts\lab\start-radius.ps1"
```

That script runs a hidden WSL keepalive process because a systemd service alone
does not keep the distribution alive. The gaming PC must be awake for lab
RADIUS authentication. Existing local router account `labtest` remains usable.

Machine-specific configuration, credentials, probe scripts and the `.env` backup
are in Git-ignored `storage/app/private/radius-lab/`. Original FreeRADIUS files
are backed up in Ubuntu at `/root/limitless-radius-original`. The application
normal desktop web server still listens on Windows loopback. A separate lab
portal listener is prepared at `192.168.88.254:8080`; its narrow firewall/DNS
and pre-login access setup must be applied before testing on the phone.

Initial observations (2026-09-15, superseded by the checkpoint above):

- Windows Ethernet address: `192.168.8.6`, gateway `192.168.8.1`.
- A TCP connection to `192.168.88.1:80` timed out. This does not prove the router
  is disconnected; its address or enabled services might differ.
- Laravel is configured locally at `http://limitless-isp-billing.test`.
- The configured RADIUS database is MySQL at `127.0.0.1:3306`, database `radius`.
  These are database settings, not a running RADIUS authentication server.
- Ubuntu WSL and Docker are installed; the Docker engine was unavailable.
  FreeRADIUS installation and service status have not yet been checked.

## 1. Connect and inspect the router

For a first lab using an existing internet router:

```text
Existing internet router LAN --> MikroTik ether1 (internet uplink)
Windows computer            --> MikroTik ether2 (management)
Test phone                  --> MikroTik Wi-Fi (later, hotspot clients)
```

Use the supplied power adapter. Keep Windows Ethernet on automatic addressing.
With the factory configuration, open `http://192.168.88.1`, or use WinBox's
Neighbors tab and connect by MAC address. Use the password printed on the label
if supplied; older units may initially use `admin` with an empty password.
Set a new administrator password in the router UI.

Keep the default configuration for the initial connection. In WinBox, open
**New Terminal** and collect these read-only results:

```routeros
/system resource print
/system package print
/interface bridge port print
/ip address print
/ip dhcp-client print
```

These identify the RouterOS version, installed wireless package, LAN bridge,
addressing, and internet uplink. Do not paste administrator passwords or a
configuration export containing secrets into chat.

Before changing interfaces, download a router backup from WinBox and use Safe
Mode for network changes. Choose update packages for this device's **SMIPS**
architecture and check free storage and the installed wireless package first.

## 2. Choose the lab service layout

Once the existing configuration is known, keep the wired management connection
outside the captive portal. A suitable proposed layout is:

| Purpose | Interface/network |
| --- | --- |
| Internet uplink | ether1, address supplied by existing internet router |
| Management and billing server | ether2, existing management LAN |
| Hotspot test | wlan1 on a separate hotspot bridge/subnet |
| Optional PPPoE test | a separate Ethernet interface, after hotspot works |

Do not enable Hotspot on the current management bridge without accounting for
the billing computer. It could put management and server access behind login.
Inspect bridges before moving ports or adding another DHCP server.

## 3. Connect the billing system to FreeRADIUS

The authentication path implemented by this repository is:

```text
Laravel --> RADIUS MySQL tables <-- FreeRADIUS <-- MikroTik <-- customer
```

- Laravel writes credentials to `radcheck` and reply attributes to `radreply`.
- FreeRADIUS must actually run on a reachable Linux host and read those same
  tables through its SQL module.
- Router authentication uses UDP 1812; accounting uses UDP 1813. Configure the
  router as a FreeRADIUS client with its actual packet source address and a
  matching shared secret.
- The address entered under MikroTik RADIUS is the reachable FreeRADIUS host,
  never `127.0.0.1` and never MySQL port 3306.
- For Windows hosting, establish UDP reachability to WSL/containers explicitly.
  A Windows TCP port proxy does not forward RADIUS UDP traffic.
- Reserve the server's LAN address after the final network layout is chosen.

First prove a FreeRADIUS authentication request succeeds, then enable RADIUS
on the selected MikroTik Hotspot profile or PPP service. Confirm accounting
records arrive in `radacct` after a real client connects.

## 4. Add the router to the tenant dashboard

Open the ISP tenant's **Admin > Network Management > Routers > Create**:

| Field | Value |
| --- | --- |
| Name | `MikroTik Lab` |
| IP address | Actual management address reachable from Laravel |
| NAS identifier | Match the chosen RouterOS system identity |
| Type | Hotspot or PPPoE, according to the first test |
| API port | 8728 if the ordinary RouterOS API is enabled for this private lab |
| API username/password | Dedicated router API account, entered privately |
| Location | Test lab |

Restrict API access to the billing/management host. Do not expose it through
the internet uplink. The RADIUS shared secret is configured separately from
the API password; this form does not register a FreeRADIUS client.

`network:monitor-routers --tenant=TENANT_ID` currently checks only whether the
API TCP port opens. An Active status does not establish successful API login,
customer authentication, or working internet access.

## 5. Verify application integration in stages

1. Confirm the MikroTik itself and a wired client have internet access.
2. Configure a separate test Hotspot and verify one local router test account.
3. Enable RADIUS and verify an application-provisioned account with the stock
   MikroTik login page; check FreeRADIUS responses and `radacct`.
4. Check actual download/upload limits and reconnection after expiry.
5. Make the tenant portal reachable from the test phone using the correct
   tenant hostname, then integrate the custom login redirect and payment flow.

The portal uses subdomain tenancy. A Windows-only `.test` hostname or hosts-file
entry does not automatically resolve on phones. Opening the server by bare IP
also does not select the tenant. The web server must listen on a LAN-reachable
address, and the router's pre-login allowlist must permit the portal and assets.

## Known project gaps to address during integration

- Custom portal CHAP handoff is implemented and tested in the application;
  physical-router verification and an actual Daraja sandbox callback are pending.
- The router create form saves a database record; it does not configure RouterOS.
- `NetworkManagementService::manageRouter()` attempts HTTP `/api` on the API
  port. That is incompatible with the native RouterOS API protocol. The current
  Filament create page does not call that method.
- Voucher, subscription, and MAC-binding package bandwidth conversion was fixed
  on 2026-09-19. Legacy `RadiusService::applyBandwidthLimits()` still accepts
  Kbps-named arguments and needs a separate units audit before using that path.
- Voucher redemption now checks provisioning success and locks the voucher row;
  failed provisioning leaves the voucher unused for retry.
- Voucher `Session-Timeout` is a per-session limit; it does not alone enforce
  a fixed expiry across reconnects. Expiry/disconnection needs separate testing.
- Payment-triggered provisioning is queued. The configured queue backend and a
  queue worker must be running for that flow.

## Official references

- [RB941-2nD specifications](https://mikrotik.com/product/RB941-2nD)
- [Device quick guide](https://help.mikrotik.com/docs/spaces/QG/pages/15303176/Quick+Guide+G12-b)
- [Hotspot setup and device-mode requirements](https://manual.mikrotik.com/docs/authentication-authorization-accounting/hotspot-captive-portal/)
- [RADIUS settings and attributes](https://help.mikrotik.com/docs/spaces/ROS/pages/328097/RADIUS)
- [Native RouterOS API](https://manual.mikrotik.com/docs/developer-guides/api/)
