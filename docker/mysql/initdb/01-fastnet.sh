#!/bin/bash
# Runs once, when the MySQL data volume is first initialised.
# Creates the central + RADIUS databases and least-privilege users from .env.production.
set -euo pipefail

mysql=(mysql -uroot -p"${MYSQL_ROOT_PASSWORD}")

"${mysql[@]}" <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS \`${RADIUS_DATABASE}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
SQL

# Stock FreeRADIUS 3.2 schema, then widen columns for ISP-namespaced identities
# ("isp_<32 hex>:<username>", see App\Services\Radius\RadiusIdentity).
"${mysql[@]}" "${RADIUS_DATABASE}" < /fastnet/radius-schema.sql
"${mysql[@]}" "${RADIUS_DATABASE}" <<SQL
ALTER TABLE radcheck     MODIFY username VARCHAR(253) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '';
ALTER TABLE radreply     MODIFY username VARCHAR(253) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '';
ALTER TABLE radusergroup MODIFY username VARCHAR(253) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '';
ALTER TABLE radacct      MODIFY username VARCHAR(253) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '';
ALTER TABLE radpostauth  MODIFY username VARCHAR(253) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL DEFAULT '';
ALTER TABLE nas          MODIFY shortname VARCHAR(64);
SQL

"${mysql[@]}" <<SQL
-- Application: central DB, every tenant DB (TENANCY_DB_PREFIX=isp_), and RADIUS data.
CREATE USER IF NOT EXISTS '${DB_USERNAME}'@'%' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON \`${DB_DATABASE}\`.* TO '${DB_USERNAME}'@'%';
GRANT ALL PRIVILEGES ON \`isp\\_%\`.* TO '${DB_USERNAME}'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE ON \`${RADIUS_DATABASE}\`.* TO '${DB_USERNAME}'@'%';

-- FreeRADIUS: read users/clients, write accounting and post-auth logs only.
CREATE USER IF NOT EXISTS '${FREERADIUS_DB_USERNAME}'@'%' IDENTIFIED BY '${FREERADIUS_DB_PASSWORD}';
GRANT SELECT ON \`${RADIUS_DATABASE}\`.* TO '${FREERADIUS_DB_USERNAME}'@'%';
GRANT INSERT, UPDATE, DELETE ON \`${RADIUS_DATABASE}\`.radacct TO '${FREERADIUS_DB_USERNAME}'@'%';
GRANT INSERT ON \`${RADIUS_DATABASE}\`.radpostauth TO '${FREERADIUS_DB_USERNAME}'@'%';
FLUSH PRIVILEGES;
SQL
