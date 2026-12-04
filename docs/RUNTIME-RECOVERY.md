# Runtime and recovery
New release installations default to Redis cache and queue after installation. File sessions remain in use. The preinstallation wizard uses file cache and synchronous queue so setup does not require Redis to be configured first. Existing installations can opt in by setting CACHE_STORE=redis and QUEUE_CONNECTION=redis in the active private .env and restarting PHP-FPM and workers. Redis must bind to a protected interface. An installation-specific Redis prefix is derived from the app key, or can be set explicitly via REDIS_PREFIX. Restore rehearsals on the same Redis server must use a separate prefix. Do not flush a shared Redis instance.

Use the example systemd worker unit after adjusting the PHP binary, user and application root. Stop workers and schedulers before taking consistent snapshots. Verify actual queue processing with:
- php artisan polyversal:runtime <32-character random hex token>
- php artisan queue:work redis --queue=diagnostics --once --tries=1 --timeout=20
- php artisan polyversal:runtime <same token> --check

## Restore onto a separate server or database
Restore only into a new protected directory with the matching compiled release. Decrypt the trusted backup in a private directory, restore the dump into a new empty PostgreSQL database, and copy private data and persistent storage. Preserve the original application encryption key. Use a distinct Redis prefix if sharing a Redis server.
Put the restored copy in maintenance mode, keep its workers stopped, and run:
php artisan polyversal:rebind-restored --database=restored_database --url=https://restore.example.com
If credentials changed, specify --host, --port, --username and --password-file (a mode-0600 file). The command checks the restored database read-only and changes only the restored copy's encrypted installation state. It cannot guarantee the database belongs to the correct backup; operators must verify the snapshot source and destination. Start the restored copy and verify login, MFA, account identities, media, settings and authorization before changing traffic. Never point a recovery rehearsal at the live database.
