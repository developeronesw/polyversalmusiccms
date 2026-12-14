# Offline signed upgrade activation — Ubuntu 24.04

The admin dashboard checks and downloads signed releases into private data/updates. The archive, .manifest and .sig files are retained. The first activation implementation is deliberately a separate root-operated CLI; the PHP web service does not gain root or code-write privileges. No official signed production package or trusted signing key is supplied in the alpha.

## Requirements
- Standard /var/www/<site> root directory on a filesystem supporting Linux renameat2 RENAME_EXCHANGE, PHP 8.3, PostgreSQL tools, Python 3, unzip, OpenSSL.
- Root-owned application executable code and trusted public PEM key outside web-writable directories. PHP-FPM runs as www-data; persistent directories are local data/ and storage/. External storage paths and S3 migration are not supported yet.
- Take and verify an encrypted offsite snapshot first. Provision a separate empty PostgreSQL database on the same server, accessible by the application database user. Do not reuse the live database.
- Drain pending queues, stop all workers, schedulers and PHP-FPM, place the application in maintenance mode. On a multi-site VPS use a separately reviewed isolated service/pool procedure; the current tool intentionally requires the default FPM service to be stopped.

Run from a trusted copy of the existing root-owned script:
bash /var/www/polyversal/bin/activate-upgrade.sh /var/www/polyversal /private/release.zip /private/release.manifest /private/release.sig /etc/polyversal/release-public.pem polyversal_next --offline-confirmed

The operator re-verifies signed manifest, archive digest and path safety, clones the database without changing the source, copies private files and app key, rebinds candidate, migrates only the clone, checks candidate health, then atomically exchanges the two root directories. A failed migration never touches the active root or original database. A failed post-exchange CLI health check exchanges back before resuming traffic. The original root/database and failed candidates remain available; do not delete them until verified backup and acceptance.

The script leaves maintenance mode and services stopped deliberately. External browser health, worker configuration and operator acceptance are required before reopening traffic. If acceptance fails before any writes resume, exchange the two directories back using the retained trusted exchange.py and resume the original application. Never roll back blindly after accepting new customer writes: that needs a forward recovery/reconciliation plan. A crash or power loss requires inspecting the retained root versions and database bindings while traffic remains stopped.

This is an offline activation foundation, not a one-click web updater. Administrator-triggered activation needs a separately provisioned, narrowly scoped deployment service and approval/audit protocol. No arbitrary web-to-root shell access.

The activation foundation also accepts canonical /srv/polyversal/<name> installations with root-owned non-writable ancestors and the isolated polyversal-music-fpm.service. It does not configure CloudPanel, modify Nginx, or verify that a site is routed to that service; operator verification is required before activation. Existing /var/www regression coverage remains. The /srv probe tests path acceptance and signature rejection, not a complete production cutover.
