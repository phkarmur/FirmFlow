# FirmFlow

FirmFlow runs on core PHP 8.4 and MySQL 8.4. The application ships its stylesheets, browser JavaScript and starter data. Setup and operation need no package manager, framework, background queue service or asset build.

See the [sandbox verification report](docs/VERIFICATION.md) for the completed feature, browser and recovery checks.

## Hosting requirements

- PHP 8.4 with PDO MySQL, Argon2id, mbstring, OpenSSL, zlib, ZIP, SimpleXML, Fileinfo and GD.
- MySQL 8.4 with permission to create tables, indexes and triggers during installation.
- A domain with HTTPS and a web document root that points to this package’s `public` directory. The included `public/.htaccess` routes requests on Apache with rewrite support.
- Writable private and public media directories outside the document root.
- PHP mail configured by the hosting provider for password resets, notification emails and the daily digest.
- A hosting-panel cron job or server scheduler for recurring work, queued email and scheduled backups.

## Start a new practice

1. Create an empty MySQL database. Copy `config.example.php` to `config.php`, then add the database connection, the website origin in `app_url` and a sender email in `from_email`. Set `base_path` only when the site is mounted in a subdirectory.
2. Generate the PAN encryption key with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Save it in `pan_key` and keep a secure copy for backup recovery.
3. Run the installer from this folder using the host’s terminal. It reads the owner password from standard input.

```bash
read -r -s firmflow_owner_password
printf '%s\n' "$firmflow_owner_password" | php bin/install.php 'Example Practice' 'Practice Owner' 'owner@example.com'
unset firmflow_owner_password
```

The installer creates the first owner and branch, financial periods, starter services and the compliance calendar. Client and task records start empty. The installer prints the owner ID. Use that ID in `operations_administrators` if the owner should have access to `/admin`. The operations console also supports configured delegates with permissions assigned through operator groups.

For a local sandbox, run `php -S 127.0.0.1:8893 -t public` with a disposable database, `app_url` set to `http://127.0.0.1:8893` and secure cookies disabled in that sandbox only. The health endpoint at `/healthz` checks MySQL and both media directories.

## Shared hosting without a terminal

FirmFlow also runs on MariaDB 10.6 or newer; the installer adapts the schema collation. When the domain cannot point at `public`, upload the whole package into the domain's folder: the root `.htaccess` passes every request to `public/` and keeps the other folders private. After filling in `config.php`, open `/setup` in a browser. It checks the server, then creates the practice and first owner. The page asks for the database password from `config.php` and stops answering once the database has tables.

## Scheduled work and backups

Configure the host to run `php /absolute/path/to/firmflow/bin/schedule.php` every minute. The runner checks job schedules and processes pending notification emails. Use `daily_backup` to enable the default daily backup. Set `backup_directory` outside the document root and set `backup_keep` to the number of complete archives to retain. A value of zero retains every archive.

- Create an archive with `php bin/backup.php create`.
- Verify an archive with `php bin/backup.php verify /path/to/archive.zip`.
- Restore with `php bin/backup.php restore /path/to/archive.zip --yes` using the matching FirmFlow schema, an empty MySQL database, two empty media directories and the original PAN encryption key.

Backups include the database and both media directories. Keep the configuration and its secrets in a separate secure location.
