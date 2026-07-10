# Deploy to Railway (throwaway demo)

This app ships a `Dockerfile` (nginx + php-fpm 8.5 in one container) and `railway.json`,
so Railway builds it directly. Tenant databases are created on demand by
`stancl/tenancy`, so the MySQL user must be able to run `CREATE DATABASE`
(Railway's default `root` user can).

## 1. Create the project
1. Push this branch to GitHub (done).
2. Railway → **New Project → Deploy from GitHub repo** → pick this repo/branch.
3. Add a **MySQL** database plugin to the project (Redis is optional — the demo
   uses the `database` cache/queue drivers).

## 2. Environment variables (service → Variables)
Use Railway's reference syntax to wire the MySQL plugin in:

```
APP_NAME=Limitless ISP
APP_ENV=production
APP_DEBUG=false
APP_KEY=            # run `php artisan key:generate --show` locally and paste
APP_URL=https://<your-railway-subdomain>.up.railway.app
LOG_CHANNEL=stderr

DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

# RADIUS is not needed for a UI demo; point it at the same MySQL so the
# connection resolves (payment-triggered RADIUS writes are no-ops here).
RADIUS_CONNECTION=mysql
RADIUS_HOST=${{MySQL.MYSQLHOST}}
RADIUS_PORT=${{MySQL.MYSQLPORT}}
RADIUS_DATABASE=${{MySQL.MYSQLDATABASE}}
RADIUS_USERNAME=${{MySQL.MYSQLUSER}}
RADIUS_PASSWORD=${{MySQL.MYSQLPASSWORD}}

CACHE_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=sync          # demo: jobs run inline, no worker service needed

# The host the PLATFORM panel + registration are served on. Set this to your
# Railway domain (no scheme). Tenant subdomains are {slug}.<this value>.
CENTRAL_DOMAIN=<your-railway-subdomain>.up.railway.app

SEED_DEMO=true                 # first deploy only, then set to false
```

## 3. Deploy
On first boot the container runs `migrate --force` (central schema) and, because
`SEED_DEMO=true`, `db:seed --class=DemoDataSeeder` (creates the `demo` tenant).
After the first successful deploy, set `SEED_DEMO=false` so restarts don't reseed.

## 4. Logins
- **Platform** (works on the Railway domain): `https://<domain>/platform/login`
  → `admin@example.com` / `password`
- **Registration**: `https://<domain>/register`

## ⚠️ The subdomain catch (important)

The **ISP Admin** and **Customer** panels resolve the tenant from the **subdomain**
(`demo.<domain>/admin`). Railway's free `*.up.railway.app` domain does **not** route
wildcard subdomains, so `demo.<your-app>.up.railway.app` won't reach the app. Two ways
to make tenant panels reachable:

- **A — Custom wildcard domain (keeps the app as-is).** If you own a domain, in
  Railway add both `isp.example.com` and the wildcard `*.isp.example.com` as custom
  domains on the service, point a wildcard CNAME at Railway in your DNS, and set
  `CENTRAL_DOMAIN=isp.example.com`. Then `demo.isp.example.com/admin` works.
- **B — Path-based tenancy.** Switch tenant resolution to a URL path
  (`/<tenant>/admin`) so everything works on the bare Railway domain with no custom
  DNS. Requires a code change to the panels/middleware.

Without one of these, only the **platform panel + registration** are usable on the
plain Railway URL.

## Notes
- **Cost**: Railway is trial credit (~$5), not free-forever — fine for a throwaway demo.
- **Scheduler/worker**: not run here (demo uses `QUEUE_CONNECTION=sync`). To exercise
  renewals/billing on a schedule, add a second Railway service with start command
  `php artisan schedule:work`, and (if you switch off `sync`) a `php artisan queue:work`
  service.
- **Reseed anytime**: the demo seeder is idempotent — set `SEED_DEMO=true` and redeploy,
  or run `php artisan db:seed --class=DemoDataSeeder --force` from the Railway shell.
