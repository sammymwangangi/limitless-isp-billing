# ISP Onboarding — Acceptance Checklist

Run this once per ISP, against the hosted FreeRADIUS and the ISP's MikroTik, before going live.
The step-by-step setup that comes before it is in [ISP_ONBOARDING_GUIDE.md](ISP_ONBOARDING_GUIDE.md).
It validates the three layers the automated tests **cannot** reach: real FreeRADIUS
authentication, real PPPoE/hotspot sessions on the router, and live M-Pesa.

> The automated test suite already proves our code writes the correct billing state and
> RADIUS rows (`tests/Feature/SubscriptionRenewalTest.php`,
> `tests/Feature/SubscriptionReactivationRadiusTest.php`). This checklist proves the
> **surrounding infrastructure** honours it.

Mark each step **PASS / FAIL** and capture the evidence noted in the "Verify" column.

---

## 0. Pre-requisites

| # | Item | Verify | Result |
|---|------|--------|--------|
| 0.1 | Tenant created on the platform, admin can log in | Admin panel loads at the ISP's domain | ☐ |
| 0.2 | Router approved and loaded by FreeRADIUS (operator) | `router:approve-connection` succeeded; `radius:sync-nas` lists the router's public IP in `radius.nas`; `docker compose restart freeradius` done | ☐ |
| 0.3 | MikroTik points at the hosted RADIUS server | `/radius` on the router lists the platform IP (`RADIUS_PUBLIC_ADDRESS`) with the enrollment secret; **Test connection** passes in the dashboard | ☐ |
| 0.4 | Tenant's M-Pesa (Daraja) credentials saved in the dashboard | Settings → Payment shows configured; "Verify connection" succeeds | ☐ |
| 0.5 | Tenant's SMS provider saved in the dashboard | Settings → SMS shows configured provider + Sender ID | ☐ |
| 0.6 | Public callback URL reachable | `MPESA_CALLBACK_URL` resolves publicly (prod domain or tunnel), returns 200 to a POST | ☐ |

---

## 1. Provisioning → RADIUS (no router needed yet)

| # | Step | Verify | Result |
|---|------|--------|--------|
| 1.1 | Create a package (e.g. "Test 10/20", 30 days) | Package appears in admin | ☐ |
| 1.2 | Create a test customer; subscribe them to the package | Subscription is `pending_payment` | ☐ |
| 1.3 | Complete payment (see §3), OR mark active in a staging env | Subscription becomes `active`; welcome SMS received | ☐ |
| 1.4 | Confirm the RADIUS user exists | `SELECT * FROM radius.radcheck WHERE username LIKE '%:<radius_username>'` shows the `isp_<hash>:` scoped row. Live Access-Accept is proven by the router login in §2. | ☐ |
| 1.5 | Confirm bandwidth attributes present | `SELECT * FROM radius.radreply WHERE username LIKE '%:<u>'` shows WISPr-Bandwidth-Max-Up/Down matching the package | ☐ |

> Tip: run `docker compose logs -f freeradius` while the router attempts a login to watch
> requests arrive. "Unknown client" means the router's source IP differs from the approved one.

---

## 2. PPPoE session on the router

| # | Step | Verify | Result |
|---|------|--------|--------|
| 2.1 | Enable PPPoE server on the MikroTik, auth = RADIUS | `/ppp/secret` empty; `/ppp/aaa` use-radius=yes | ☐ |
| 2.2 | Dial in from a client with the customer's credentials | Session establishes; client gets an IP | ☐ |
| 2.3 | Confirm accounting flows back | `SELECT * FROM radius.radacct WHERE username LIKE '%:<u>'` has an open session row | ☐ |
| 2.4 | Run a speed test | Throughput is capped at the package profile | ☐ |

*(No physical router? Use a MikroTik **CHR** — free RouterOS VM in VirtualBox/Proxmox — as the NAS.)*

---

## 3. Payment (M-Pesa STK)

| # | Step | Verify | Result |
|---|------|--------|--------|
| 3.1 | From the customer portal, click **Pay with M-Pesa** | STK prompt arrives on the customer's phone | ☐ |
| 3.2 | Enter PIN | Callback lands; payment → `completed`, subscription → `active` | ☐ |
| 3.3 | Confirm the charge hit the **ISP's own** Paybill/Till | Funds appear in the tenant's Daraja account, not a shared one | ☐ |
| 3.4 | Confirm `next_billing_date` advanced ~30 days | Subscription record shows the next cycle date | ☐ |
| 3.5 | Confirm invoice + receipt SMS | Invoice `paid`; confirmation SMS received | ☐ |

---

## 4. Suspension on expiry (the disconnect path)

| # | Step | Verify | Result |
|---|------|--------|--------|
| 4.1 | Backdate the subscription's `end_date`/`next_billing_date` to the past | (staging) via tinker in tenant context | ☐ |
| 4.2 | Run `php artisan radius:monitor-usage` | Subscription → `suspended`, customer `is_active=false` | ☐ |
| 4.3 | Confirm the RADIUS block | Router login is rejected; `radcheck` has `Auth-Type=Reject` | ☐ |
| 4.4 | Confirm the live PPPoE session drops | Client loses connectivity within the accounting interval | ☐ |

---

## 5. Renewal & reactivation (the highest-risk path)

This is the step most likely to fail in production and the one ISPs must sign off personally.

| # | Step | Verify | Result |
|---|------|--------|--------|
| 5.1 | Run `php artisan subscriptions:process-renewals --tenant=<id>` | Suspended/expired sub → `pending_payment`; renewal SMS received | ☐ |
| 5.2 | Customer pays via the portal (or auto-pay STK if opted in) | Payment `completed`; subscription `active` again | ☐ |
| 5.3 | **Confirm the reject was lifted** | `radcheck` has **no** `Auth-Type=Reject`; customer `is_active=true` | ☐ |
| 5.4 | Confirm access restored | PPPoE/hotspot login succeeds again | ☐ |
| 5.5 | Confirm no double-charge | Exactly one new payment/invoice for the cycle | ☐ |

---

## 6. Hotspot (only if the ISP sells hotspot)

| # | Step | Verify | Result |
|---|------|--------|--------|
| 6.1 | MikroTik hotspot server points auth at RADIUS | `/ip/hotspot/profile` use-radius=yes | ☐ |
| 6.2 | Connect a device, authenticate at the captive portal | Session authorises via RADIUS | ☐ |
| 6.3 | Confirm plan/bandwidth applies | Throughput capped per package | ☐ |

---

## Sign-off

| Role | Name | Date | Result |
|------|------|------|--------|
| ISP admin | | | ☐ PASS / ☐ FAIL |
| Platform engineer | | | ☐ PASS / ☐ FAIL |

**Note:** RADIUS usernames are stored scoped per ISP (`isp_<hash>:<username>`); customers and
routers always use the plain username. A `radtest` from inside the freeradius container uses
the `localhost` scope, so it cannot test an ISP's users directly. Test through the router.
