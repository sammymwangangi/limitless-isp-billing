# Local lab recovery

For implemented features, outstanding work and online launch criteria, see the
[online ISP readiness report](ONLINE_ISP_READINESS_REPORT.md).

`scripts/lab/install-recovery.ps1` registers **Limitless Lab Recovery** for the
current Windows user's sign-in. It uses that user's WSL distribution, runs hidden,
stores no Windows password, and retries failed startup up to 12 times at one-minute
intervals. MySQL80 is already configured for automatic Windows service startup.

This is sign-in recovery, not unattended startup before sign-in. The PC must be
powered on and signed in after an outage. BIOS power restoration settings and UPS
operation have not been tested. The task is not a continuous service watchdog.

The launcher waits for MySQL and the reserved PC address 192.168.88.254, starts
FreeRADIUS/WSL, the sandbox database worker, loopback admin site, LAN portal and
callback tunnel. Existing processes are reused. LAN services start even if the
internet tunnel is temporarily unavailable. Health checks cover HTTP pages,
RADIUS service state, public callback health and an actual tenant queue job.

## Verify after restart

1. Save work and restart Windows normally, then sign in as the same user.
2. Leave MikroTik and XM286 powered on. Wait one to two minutes.
3. Run `powershell -ExecutionPolicy Bypass -File scripts/lab/check-lab.ps1` from
   the project directory. All checks should be true.
4. Force a fresh PPPoE login with
   `/ppp active remove [find where name="miricho-pppoe-lab"]` on MikroTik.
   Confirm automatic reconnection, RADIUS flag and browsing. A session that
   simply survives the PC restart does not prove authentication recovered.
5. Verify a fresh Hotspot login and portal access too.

Health results and startup logs are in the ignored private radius-lab directory:
`recovery-health.json` and `recovery.log`. Do not publish private tunnel files.

Cloudflare Quick Tunnel hostnames change when the tunnel restarts. The launcher
updates the local callback URL for subsequent lab payment requests. This does
not recover callbacks for payments sent to an old hostname during an outage.
Do not start a payment during the restart test. Reliable payment recovery requires
a stable public callback endpoint; Quick Tunnels remain temporary.

The launcher now starts a separate payment reconciliation process. Each minute
it checks Miricho sandbox payments that have been pending for at least two
minutes and are less than 24 hours old. It queries each payment at most once
every two minutes, up to 50 per pass. Only an authenticated, explicit gateway
success settles the payment and queues subscription/RADIUS activation. Unknown
responses remain pending; payments older than 24 hours require operator review.
No new STK prompt is sent by this process. A late callback cannot renew twice.

`check-lab.ps1` checks its heartbeat under `reconciliation`, and tests both the
callback health page and an empty POST to the private callback route. In a
deployed environment, run Laravel's scheduler; `payments:reconcile-mpesa` is
scheduled every minute. The lab process does not depend on the scheduler.

Acrylic DNS Proxy caches negative DNS replies for 60 minutes on this PC.
The callback launcher waits for public DNS before querying the local resolver.
If a stale negative entry already exists, an administrator can run
`Restart-Service AcrylicDNSProxySvc; Clear-DnsClientCache` in elevated PowerShell.
The diagnostic `php scripts/lab/inspect-pppoe-payment.php probe-callback`
uses only an already completed payment and verifies that its expiry is unchanged.
An optional IPv4 argument tests a publicly resolved address with TLS hostname
verification intact; this diagnoses the proxy but does not fix local DNS.

Manual recovery: `powershell -ExecutionPolicy Bypass -File scripts/lab/start-lab.ps1`.
Disable automatic recovery: `Disable-ScheduledTask -TaskName 'Limitless Lab Recovery'`.
