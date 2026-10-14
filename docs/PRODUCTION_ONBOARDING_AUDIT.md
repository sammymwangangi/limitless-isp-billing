# Hosted ISP onboarding audit — 23 September 2026

## Product contract

One hosted platform serves independent ISPs. Each ISP registers, connects its
MikroTik, configures packages and collection of subscriber payments, verifies a
test customer, and buys a platform subscription. Nontechnical owners should not
need PowerShell, SQL, FreeRADIUS configuration or developer intervention for daily
operation. Initial physical installation can be assisted and must say so clearly.

Subscriber money belongs to the ISP's payment account. Platform subscription money
belongs to the platform operator. Keep their credentials, invoices, callback
registries and entitlements separate. M-Pesa is the initial platform-checkout
assumption, not a claim that platform checkout has already been implemented.

**Current verdict: suitable for a supervised pilot, not an independent paid launch.**
The local hardware tests establish a working network path for Miricho. They do not
establish isolation or self-service onboarding for multiple unrelated ISPs.

## Findings and acceptance criteria

| Stage | Evidence in repository / lab | Required launch result |
|---|---|---|
| Signup and trial | `TenantRegistrationController` provisions tenant DB/admin; previously hard-coded HTTP and accepted invalid DNS labels. Fixed redirect scheme, reserved labels, signup throttle and configured domain display in this change. | Fresh signup on deployed wildcard DNS/TLS, verification/recovery email, login and usable setup page. Handle provisioning failure without abandoned tenants. |
| Guided setup | Checklist previously omitted routers and treated saved credentials as completion. Added router registration, active plan/customer checks, optional SMS, explicit saved-setting status and permanent Getting started guide. | Owner sees exactly what is saved and what has been verified. Real test evidence is tenant- and router-scoped. |
| Router inventory | Router CRUD is separate from RADIUS and no lab router was registered. CreateRouter saves a record directly; NetworkManagementService is not a real MikroTik onboarding path. | Register once, assign a tenant-owned router identity, provision the secure connection, verify the identity, then show it in inventory. |
| Cloud reachability | Lab uses PC 192.168.88.254, WAN behind Safaricom; different ISPs can use identical private subnets. | Platform-managed outbound tunnel or equivalent secure transport with unique tenant/router addressing. No instruction to expose router admin/API ports publicly. |
| Router API | NetworkManagementService, DeviceMonitoringService, NetworkHealthService send HTTP POST `/api` with JSON credentials to default port 8728. RouterHealthService tests TCP reachability only. | Choose RouterOS API over TLS or authenticated HTTPS REST; validate server identity, constrain destinations and permissions, and use real RouterOS commands. A reachable TCP port must not count as successful authentication. |
| Router credentials | Router model has a plain `api_password` field; existing records need a migration strategy. | Encrypt at rest, hide serialization/form rehydration, preserve existing credentials on blank edits, dedicated restricted router account. |
| Network isolation | RadiusProvisioner, RadiusExpiry, activation listener and RadiusService use one `radius` connection keyed by username. Tenant DB uniqueness does not stop two ISPs using the same RADIUS username. | Bind trusted NAS identity to ISP; namespace credentials and scope all writes, reads, accounting and disconnects. Prove that identical usernames/MACs/private IPs across two ISPs cannot collide or authenticate through the wrong NAS. |
| Hotspot multi-router login | HotspotLogin uses global `hotspot.tenant`, `login_url`, `status_url`; current redirect HTML is lab-specific. | Router-scoped trusted login destinations and generated portal configuration per ISP/router; prevent cross-ISP grants and arbitrary redirect/post targets. |
| Inventory and usage | FreeRADIUS radacct has sessions; Devices/online metrics use tenant devices and last_seen. No established accounting-to-inventory ingestion. | Start/Interim/Stop events link to the correct ISP/customer/device/router, show freshness, and close stale sessions after NAS restart. |
| Subscriber payment | Physical Hotspot and PPPoE renewal passed; tenant callback registry exists. Callback handler updates completed payments again and recalculates expiry for every successful delivery. Payment creation mixes package amount with an invoice total including an extra 16%. | Idempotent settlement, duplicate/out-of-order callback tests, receipt/amount validation, explicit tax policy, durable provisioning retries and reconciliation when callbacks are missed. |
| PPPoE renewal UI | Physical payment test required `scripts/lab/test-pppoe-payment.php`. | Owner/customer can renew the correct existing account through the product without a lab script or accidental new customer. |
| Platform purchase | trial-expired links to email; Plan pricing labels mix hard-coded USD, percentages and KES. No complete platform payment-to-entitlement checkout found. | Central plan catalog, explicit KES quote/subscriber-count snapshot, platform M-Pesa credentials, idempotent payment confirmation, activation/renewal, invoice and grace policy. ISP can access billing after trial expiry. |
| Operations | Windows sign-in recovery passed service-stop simulation; actual restart deferred by user. Quick Tunnel hostname changes on restart. | Supervised production workers/RADIUS, scheduler, stable public callback, backups with restore exercise, monitoring and credential rotation. Pending payments survive restart through reconciliation. |

## Verified hardware evidence

- MikroTik hAP lite RB941-2nD, RouterOS 7.20.8; FreeRADIUS on local WSL.
- Hotspot: voucher and payment login, logout/reconnect, expiry denial, payment renewal.
- PPPoE: XM286, RADIUS login, dynamic queue 2M/5M; measured 2.04 Mbps up and
  5.12 Mbps down; accounting Start/Interim/Stop captured.
- PPPoE expiry: Session-Timeout logged; renewal of subscription 10 completed on
  23 September, with new expiry 24 September 18:02:38 EAT and automatic reconnect.
- These are lab observations, not deployed multi-ISP production acceptance.

## Delivery order

1. Honest guided setup and signup foundation (implemented in this change).
2. Router connection architecture, NAS ownership and RADIUS isolation together.
   Do not automate router onboarding on top of globally colliding credentials.
3. Router/device inventory ingestion and one-button connection diagnostics with
   a documented assisted-install path for owners who need it.
4. Subscriber checkout/renewal idempotency and recovery; per-router Hotspot setup.
5. Central M-Pesa platform checkout and paid entitlements from a single plan catalog.
6. Two-ISP end-to-end acceptance and production outage/restore exercise.

## Two-ISP acceptance run

Use new ISP A and ISP B, not a preconfigured Miricho account. Each must independently
complete signup, router setup, package/customer creation and one small payment.
Deliberately reuse subscriber usernames and private subnets. Verify neither tenant
can access, authenticate, modify or disconnect the other's devices. Verify expired
accounts cannot reconnect, payment renews the same account, repeated callbacks do
not extend service twice, and platform subscription payment changes only the payer's
platform entitlement. Run the owner-facing journey without terminal commands.

The older `ISP_ONBOARDING_ACCEPTANCE_CHECKLIST.md` is an engineer-assisted lab
checklist. Its per-ISP `.env` changes and SQL/terminal instructions are not the
onboarding contract for this hosted product.

## Verification of this change

- OnboardingChecklistTest: 3 tests / 13 assertions.
- Targeted SettingsAndDashboardTest checks: 2 tests / 12 assertions.
- TenantRegistrationTest: 15 tests / 41 assertions, including DNS labels and HTTPS.
- Browser: created a fresh temporary ISP through the public registration form,
  signed in, reached Getting started, and inspected dashboard setup links. No
  browser errors reported. Removed the temporary ISP after verification.
- Existing Miricho network configuration and paid entitlements were not altered.

Protocol references: MikroTik [API](https://help.mikrotik.com/docs/spaces/ROS/pages/47579160/API)
and [REST API](https://help.mikrotik.com/docs/spaces/ROS/pages/47579162/REST%2BAPI).
