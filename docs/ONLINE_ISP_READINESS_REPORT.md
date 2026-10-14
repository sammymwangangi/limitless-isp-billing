# Limitless ISP Billing: online launch readiness report

**Assessment date: 26 September 2026**  
**Scope: hosting the platform online for independent ISPs to manage customers, collect payments, and control internet access.**

## 1. Overall assessment

The system has a working application and a physically tested local network/payment foundation. It is suitable for continued development and supervised lab testing. **It is not yet ready to hand to unrelated ISPs as a finished, independently operated online service.**

Uploading the website alone will not complete the product. Hosted operation also needs reliable connections to each ISP's routers, working production payment accounts, correctly scheduled billing and expiry tasks, isolation between ISPs, and recoverable server operations.

This report separates three kinds of evidence:

- **Verified in the lab:** observed on the Miricho setup or confirmed by the user.
- **Implemented:** present in the repository, sometimes with automated tests; this does not establish a successful production deployment.
- **Pending:** unfinished work or acceptance evidence still required before launch.

The report reflects code inspection and recorded tests in this project. It is not an independent security audit or a claim that the full test suite was rerun for this report. The older [23 September audit](PRODUCTION_ONBOARDING_AUDIT.md) is historical; several findings there have since been addressed.

## 2. What we already have

| Area | Available now | Evidence and limits |
|---|---|---|
| ISP accounts | Tenant registration, separate tenant databases, ISP administration, trial/plan records, branding and setup guidance. | Controllers, tenant middleware and feature tests exist. A fresh hosted ISP onboarding journey still needs acceptance testing. |
| Subscriber administration | Customers, packages, subscriptions, invoices, payments, transactions and vouchers. | Screens and models exist. Some forms still expose raw IDs, free-text states or internal data and need operational polish. |
| PPPoE access | MikroTik and XM286 authentication through FreeRADIUS; package bandwidth and expiry attributes. | Real login, browsing, accounting and expiry rejection have been observed. The lab used a 2 Mbps upload / 5 Mbps download package. |
| Hotspot access | Branded portal, voucher redemption, M-Pesa purchase, existing-access login and router handoff. | Physical phone purchase/login and browsing were reported and recorded. Current lab URLs and network rules are specific to Miricho. |
| STK payments | Tenant-specific Daraja credentials, payment records, central transaction-to-ISP mapping and subscription activation. | Real lab payments have completed. Credentials remain sandbox-configured; these tests do not establish production merchant readiness. |
| Duplicate callback protection | Terminal STK payments are not activated again; successful callbacks validate receipt presence and amount. | Covered by targeted callback tests. This does not establish complete protection for every payment channel or failure scenario. |
| Missed STK callbacks | Authenticated gateway queries can settle confirmed payments and queue activation. | Implemented and running in the lab. Tests cover recovery, duplicate processing and tenant/amount guards. A new physical payment after this change remains to be verified without manual assistance. |
| Paybill/Till foundation | C2B callback handling, customer matching and an unmatched-payment reconciliation screen. | Code and feature tests exist. A real Paybill/Till payment-to-PPPoE-renewal test has not been completed. |
| RADIUS isolation | Tenant-prefixed internal usernames and tenant-context checks. | Isolation tests and a real UDP probe script exist. Full hosted two-ISP acceptance remains pending. |
| Router management foundation | Router registration, operator-approved connections, encrypted connection secrets and certificate-verified HTTPS REST with restricted commands. | Implemented with router-onboarding tests. Cloud-to-router connectivity and simple remote onboarding are not yet an established service. |
| ISP platform billing | Platform plan/invoice logic and manual invoice settlement, separate from subscriber collections. | Implemented foundation. Automated ISP subscription checkout is still pending. |
| Notifications and reporting | Tenant SMS integrations, reminders, dashboard/usage services and related tests. | Production delivery, accurate accounting ingestion and recurring execution still need verification. |
| Local recovery | Windows sign-in recovery starts lab services, queue processing and reconciliation; health checks exercise services. | Recovery after shutdown has been checked. This depends on the local PC and Windows sign-in. |
| Deployment foundation | Dockerfile, container configuration and Railway deployment notes. | Existing Railway instructions describe a disposable demonstration, not an approved production deployment. |

### Recorded verification

- The latest recorded health check on 26 September at approximately 18:02 Nairobi time passed all seven checks: MySQL, RADIUS, admin, portal, callback, queue and reconciliation.
- Automatic recovery recorded a successful run at 17:08 that day.
- The most recent targeted callback/reconciliation and subscription-reactivation run passed **18 tests with 76 assertions**. This is a targeted result, not a full-suite certificate.
- Public callback POST testing succeeded and did not extend an already completed payment's subscription.
- The user confirmed PPPoE browsing after payment #7 was manually reconciled against a successful gateway query. That was before automatic recovery was added, so it is not proof of a fully automatic new payment cycle.

## 3. Payment collection required for real ISPs

The product must support how customers actually pay. A customer portal is useful, but it must not be a prerequisite for renewing by Paybill.

| Method | Required customer experience | Work still required |
|---|---|---|
| Paybill | Customer pays the ISP's business number using a unique customer account reference. The existing subscription renews and internet returns. | Production merchant onboarding, durable public C2B endpoint, unique account references, reliable matching, settlement and physical renewal test. |
| Till / Buy Goods | Customer pays the Till; the system assigns the confirmed payment to the right subscriber. | Confirm supported merchant integration and actual notification fields. Do not guess when a phone matches multiple accounts or someone pays for another customer; provide staff assignment. |
| Personal M-Pesa transfer | Staff verify receipt in the provider's receiving account and credit the correct customer. | A usable, permission-controlled verified-payment workflow with unique receipt checks, audit history and activation. Do not promise automatic personal-wallet integration without a supported provider. |
| STK prompt | Customer or authorized staff requests payment for an existing subscription; payment confirmation restores service. | Replace routine lab-script use with a product action, verify production credentials, and complete a fresh automatic physical test. |
| Cash or bank transfer | Authorized staff record a verified payment against the customer/invoice. | Controlled settlement and activation, rather than relying on a generic payment edit form. |

All methods need agreed treatment of partial payments, accumulated credit, overpayments, early renewal, multiple subscriptions, reversals and refunds. Early payment must not silently discard already purchased time. Repeated or simultaneous notifications must not credit the same receipt twice.

The existing C2B path has specific gaps: it selects a customer's latest eligible subscription, phone fallback can be ambiguous, and activation relies on the stored status already being expired/suspended/pending. A subscription incorrectly left as active after its end date can therefore be recorded as paid without renewal. These must be corrected before advertising automatic Paybill/Till renewal.

The automatic STK recovery process checks pending transactions between two minutes and 24 hours old, with throttling and a per-pass limit. Uncertain responses remain pending. Older payments need operator review. This mechanism does **not** recover all missing C2B or personal-transfer notifications.

## 4. Launch blockers and acceptance criteria

| Priority | Work | Required evidence before release |
|---|---|---|
| P0 | Production hosting and domains | Central site, ISP subdomains, TLS, database, persistent storage, FreeRADIUS, queue workers and scheduler operate on hosted infrastructure without this Windows PC. Demo accounts/seeding are excluded. |
| P0 | Remote router connectivity | An approved secure transport connects the platform to each ISP's MikroTik, including sites behind NAT. Separate ISPs may reuse private subnets without collisions. Router administration is not exposed indiscriminately to the internet. |
| P0 | Payment onboarding and settlement | Each enabled payment method has a verified production integration or explicit verified-manual workflow. Subscriber funds are attributed to the correct ISP. Unmatched funds are visible and recoverable. |
| P0 | Subscription expiry and renewal | Dashboard state, dates, billing state and RADIUS agree. Expiry rejects new logins and ends access as intended; a verified payment restores the same account. No developer edits are needed. |
| P0 | Active scheduler registration | Required expiry, reminders, renewal, monitoring and platform-billing tasks appear in `schedule:list` and run in the correct tenant context. Failures generate alerts. |
| P0 | Isolation and access control | Two unrelated ISPs cannot see, alter, authenticate, credit or disconnect each other's accounts, payments, routers or sessions. Test reused usernames, MACs and private addresses. |
| P0 | Payment endpoint protection | Validate how production notifications are trusted, validate payloads, constrain manual actions, protect credentials and prevent forged confirmations from granting service. Receipt/amount matching alone is not a complete origin check. |
| P0 | Backups and recovery | Restore central and tenant databases, RADIUS data, uploaded files and required encryption keys into a clean environment. Demonstrate that service and payment records remain consistent. |
| P0 | Full hosted acceptance | Complete signup, assisted router setup, subscriber creation, payment, expiry, renewal and restart recovery for at least two ISPs on the target deployment. |
| P1 | Owner usability | Clear customer/account selectors, supported statuses, correct local timestamps, meaningful errors and connection diagnostics. Normal operation does not require scripts, SQL or developer intervention. |
| P1 | Platform subscription collection | A defined process collects the ISP's fee for using this software, separate from its subscriber money. Manual verified settlement can support an assisted pilot; self-service paid launch needs checkout and entitlement handling. |
| P1 | Operational visibility | Accurate online/offline and usage displays, stale-session cleanup, payment/job alerts, logs, support procedures and a documented escalation path. |

P0 items block a real online pilot handling customer service and money. P1 items must either be completed or explicitly covered by documented operator assistance for a limited pilot; they cannot be presented as finished self-service features.

### Specific defects confirmed during this review

1. **Stale subscription state:** subscription #10 still displayed active after its expiry while RADIUS rejected access. Network enforcement works, but the application lifecycle is inconsistent.
2. **Scheduler gap:** `php artisan schedule:list` currently lists only `payments:reconcile-mpesa`. Other schedules exist in the legacy console kernel but are not shown in the active runtime. Do not assume those jobs run because their code exists.
3. **Subscription edit form:** start/end fields are date-only although precise expiry times matter. The screenshot also showed internal custom attributes as `[object Object]`; the form uses a plain textarea for this structured field. Preserve timestamps and structured data when saving.
4. **Local-only portal reachability:** the portal is bound to a private PC address and its firewall permits the Hotspot subnet. It is not an internet-facing PPPoE renewal service and is not reachable simply because someone joins XM286 Wi-Fi.
5. **Temporary callbacks:** Quick Tunnel hostnames change. Startup DNS handling and STK recovery improve the lab, but production needs durable endpoint addresses and monitored services.

## 5. Proposed delivery order

### Phase 1: finish subscriber money-to-service handling

Correct expiry status and scheduling; complete Paybill/Till and verified-manual settlement; add an operator renewal action; implement the agreed credit and early-renewal rules. Keep payment receipt, subscription extension and RADIUS provisioning traceable. Test uncertain gateway results, duplicate receipts, callbacks arriving late and failed provisioning retries.

**Exit condition:** a supported payment renews the correct expired PPPoE account and restores browsing without developer intervention. Unmatched/partial payments remain visible and are not falsely reported as successful renewals.

### Phase 2: establish the hosted environment and router connection

Choose the production domain and hosting layout, deploy application/database/RADIUS components, configure persistent storage and supervised workers, and register all schedules. Establish secure connectivity and identity for each ISP's routers. Replace Miricho-specific Hotspot URLs and configuration with trusted per-ISP/per-router settings.

**Exit condition:** a router outside the lab authenticates and accounts against the hosted platform, and services recover after a host restart without Windows sign-in.

### Phase 3: make ISP operation supportable

Finish setup diagnostics, payment instructions, customer account references, safe forms, notification delivery and a documented assisted-install process. Define support access, audit records, customer data handling and ISP platform-fee collection. Provide a visible review queue for unresolved payments and failed activation jobs.

**Exit condition:** an ISP owner can perform daily work through the product. Any assistance still required is documented and clearly communicated.

### Phase 4: validate and release a limited online pilot

Run automated checks against the release, two-ISP acceptance, payment-channel tests, outage tests and a backup restore exercise. Start with a small agreed deployment and review errors before broader onboarding.

**Exit condition:** documented evidence satisfies the launch checklist below; known limitations are accepted explicitly and do not risk incorrect payment credit or cross-ISP access.

## 6. Release acceptance checklist

- [ ] New ISP registers and signs in using its hosted HTTPS address.
- [ ] Its router is securely enrolled and independently verified.
- [ ] A second ISP using overlapping local addresses and subscriber names remains isolated.
- [ ] Hotspot purchase/voucher login works on the hosted configuration, if offered.
- [ ] PPPoE authentication, bandwidth limits, accounting and expiry work on real hardware.
- [ ] Every advertised payment method has a completed real test or a documented verified-manual workflow.
- [ ] An expired PPPoE customer can pay without relying on the disconnected internet connection, and service returns automatically after verified settlement.
- [ ] Duplicate, missing, delayed, incorrect-reference and insufficient payments behave predictably.
- [ ] Queue failures and unresolved payments can be retried/reviewed without double renewal.
- [ ] Required schedules run; visible subscription status matches actual entitlement.
- [ ] A server restart and a clean backup restore have passed.
- [ ] Roles, secrets, public endpoints and tenant boundaries have undergone a focused security review.
- [ ] Support instructions, monitoring, operator responsibilities and platform-fee arrangements are ready.

## 7. What can wait

A dedicated customer PPPoE portal can follow a pilot if Paybill/Till instructions and verified operator assistance provide a complete renewal route. Additional gateways, a mobile app and expanded analytics can also wait. Reliable payment attribution, expiry enforcement, isolation and recovery cannot.

No completion percentage or launch date is assigned here: the remaining work depends on production merchant access, hosting decisions, router connectivity and physical acceptance results.

## 8. Evidence references

- Local recovery and operating instructions: [LAB_POWER_RECOVERY.md](LAB_POWER_RECOVERY.md).
- Physical Hotspot/payment observations: [LAB_PORTAL_TEST.md](LAB_PORTAL_TEST.md).
- Router lab topology: [MIKROTIK_RB941_LAB_SETUP.md](MIKROTIK_RB941_LAB_SETUP.md).
- Current demo deployment limits: [DEPLOY_RAILWAY.md](DEPLOY_RAILWAY.md).
- Payment and C2B implementation: `app/Services/PaymentService.php`, `app/Http/Controllers/Api/MpesaCallbackController.php`, `app/Http/Controllers/Api/MpesaC2bController.php`.
- Recovery and active scheduling: `app/Console/Commands/ReconcileMpesaPayments.php`, `routes/console.php`, `app/Console/Kernel.php`.
- Router and RADIUS foundations: `app/Services/RouterApi.php`, `app/Services/RouterRegistration.php`, `app/Services/Radius/RadiusIdentity.php`.
- Relevant tests include `MpesaCallbackTenantResolutionTest`, `SubscriptionReactivationRadiusTest`, `MpesaC2bTest`, `PaymentReconciliationTest`, `RadiusIsolationTest`, `RouterOnboardingTest`, `TenantRegistrationTest` and `TenantBillingTest`. Test presence is not evidence that every test passed in this assessment.
