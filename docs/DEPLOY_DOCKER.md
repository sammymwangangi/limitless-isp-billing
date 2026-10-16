# Production deployment (Docker) — fastnetbilling.co.ke

Everything runs from `docker-compose.yml` on one host:

| Service      | Purpose                                                             | Exposed            |
|--------------|---------------------------------------------------------------------|--------------------|
| `caddy`      | HTTPS (Let's Encrypt), reverse proxy, on-demand certs for ISP subdomains | 80, 443 tcp/udp |
| `app`        | nginx + php-fpm; runs central + tenant migrations on start          | internal only      |
| `worker`     | `queue:work redis`                                                  | —                  |
| `scheduler`  | `schedule:work`                                                     | —                  |
| `mysql`      | MySQL 8.4: `fastnet_central`, `radius`, and one `isp_<id>` DB per ISP | 127.0.0.1:3306   |
| `redis`      | Queue backend                                                       | —                  |
| `freeradius` | FreeRADIUS 3.2 backed by the `radius` DB                            | 1812, 1813 udp     |

## DNS

Both records point at the server IP:

```
fastnetbilling.co.ke     A  <server-ip>
*.fastnetbilling.co.ke   A  <server-ip>
```

ISPs live at `<slug>.fastnetbilling.co.ke`. Caddy gets each subdomain's certificate on the
first visit, after asking the app (`/_internal/tls-ask`) whether that tenant exists.
Unknown hosts get no certificate.

## First install

```bash
cp .env.production.example .env.production
# Fill in: APP_KEY (base64:$(openssl rand -base64 32)), DB_PASSWORD (= RADIUS_PASSWORD),
# MYSQL_ROOT_PASSWORD, FREERADIUS_DB_PASSWORD, RADIUS_LOCAL_SECRET, M-Pesa, SMS, mail.
chmod 600 .env.production

docker compose up -d --build
```

The first MySQL boot runs `docker/mysql/initdb/01-fastnet.sh`, which:

- creates the databases;
- loads the FreeRADIUS schema;
- widens `username` columns for ISP-namespaced identities;
- creates least-privilege users.

It runs **only** on an empty `mysql_data` volume. If you change DB passwords in
`.env.production` later, also change them in MySQL.

Create a platform admin (central `/platform` panel):

```bash
docker compose exec app php artisan tinker --execute '
$r = Spatie\Permission\Models\Role::firstOrCreate(["name"=>"super-admin","guard_name"=>"web"]);
App\Models\User::updateOrCreate(["email"=>"you@example.com"],
  ["name"=>"Platform Admin","password"=>Hash::make("CHANGE-ME"),"type"=>"admin"])->assignRole($r);'
```

## Deploying updates

```bash
git pull
docker compose up -d --build     # app runs migrate + tenants:migrate on start
```

## FreeRADIUS and routers

Every SQL lookup is namespaced by the NAS client's `shortname`. The lookup key is
`sql_user_name = "%{client:shortname}:%{User-Name}"`. The app writes users as
`isp_<sha256(tenant)[0:32]>:<username>` (`App\Services\Radius\RadiusIdentity`). A router
can therefore only authenticate its own ISP's customers. Accounting pins `NAS-IP-Address`
to the packet source.

Routers are FreeRADIUS clients from the `nas` table. Once a router connection is approved
(`php artisan router:approve-connection ...`), sync and reload:

```bash
docker compose exec app php artisan radius:sync-nas
docker compose restart freeradius
```

On the MikroTik, point RADIUS at the server's public IP (auth 1812, acct 1813) with the
connection's `radius_secret`. The router must reach the server from the approved
`source_ip` (its public/NAT address).

Local auth test:

```bash
docker compose exec freeradius sh -c 'radtest <user> <pass> 127.0.0.1 0 "$RADIUS_LOCAL_SECRET"'
# looks up "localhost:<user>" in radcheck
```

## Operations

```bash
docker compose ps
docker compose logs -f app worker scheduler freeradius
docker compose exec app php artisan <command>

# Backup all databases
docker compose exec mysql sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --all-databases --single-transaction' \
  | gzip > backup-$(date +%F).sql.gz
```

Persistent data is in the volumes `mysql_data`, `app_storage` (tenant files),
`redis_data` and `caddy_data` (certificates). Back up `mysql_data` and `app_storage`.

## Firewall

Allow 22/tcp, 80/tcp, 443/tcp+udp, 1812-1813/udp. Docker-published ports bypass `ufw`.
MySQL is bound to loopback only; reach it with `ssh -L 3306:127.0.0.1:3306`.
