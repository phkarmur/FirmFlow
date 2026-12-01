# Backup and rollback

## Back up a release

Keep `APP_KEY`, `PAN_ENCRYPTION_KEY`, and infrastructure credentials in your secret store. Migrated practice backups contain the MySQL database and public and private media. For a consistent snapshot across the database and uploads, briefly pause web writes, the queue and scheduled jobs before taking the snapshot.

Install the MySQL client utilities. Set `FIRMFLOW_BACKUP_DIRECTORY` to a restricted persistent directory and `FIRMFLOW_MYSQLDUMP` if `mysqldump` is outside the service PATH. Run with an account that can read the database and export its table and trigger definitions.

```bash
php artisan firmflow:backup
php artisan firmflow:verify-backup /protected/backups/firmflow-EXAMPLE.zip
```

Keep verified copies in your backup storage under the same access controls as production practice data. Set `FIRMFLOW_BACKUP_DAILY=true` to run a daily backup at 01:30 Asia/Kolkata. Manual and scheduled runs retain the newest 14 verified archives by default. Set `FIRMFLOW_BACKUP_KEEP=0` if your infrastructure manages retention, or use `--keep=N` for a single run.

## Recover to a separate environment

1. Provision a new empty MySQL database and two separate empty media directories. Reuse the application version and encryption secrets from the backup.
2. Point an isolated Laravel release at the empty database using an account with privileges confined to that database. Set `FIRMFLOW_MYSQL` if the `mysql` client is outside the service PATH.
3. Verify the trusted archive and restore it into the isolated database and media directories. If recovery fails after imports start, use fresh empty targets for the next attempt.
4. Run any pending migrations in the restored environment. Point the application at the restored media roots and ensure the app service owns its files. Keep external mail and scheduled jobs disabled while testing. Check health, owner login, clients, tasks, attachments and both audit triggers.
5. Plan the traffic switch after recovery checks and preserve the current release and database until the restored release is accepted.

Run these commands from the isolated release.

```bash
php artisan firmflow:restore-backup "$backup_archive" --verify
php artisan firmflow:restore-backup "$backup_archive" --yes \
  --public-media="$restore_public" --private-media="$restore_private"
php artisan migrate --force
```

## Roll back a deployment

For a code-only deployment with compatible schema, switch the release symlink to the previous version, refresh caches, restart the workers and rerun health and smoke checks.

For an incompatible schema change, restore the matching pre-release database and media into an isolated environment first. Review writes made since the snapshot before deciding whether to switch traffic. The fresh-start migration leaves the source Django service and its data untouched. If the initial cutover is rolled back, route traffic to that service and preserve new Laravel records for business review.
