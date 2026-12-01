# Fresh deployment

Use a new MySQL 8.4 schema with InnoDB and utf8mb4. Run the installation commands in [README](../README.md). The migration starts with a new database and creates the starter practice data through `firmflow:initialize`.

For deployment, set `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` to the canonical HTTPS URL and `SESSION_SECURE_COOKIE=true`. Store `APP_KEY`, the database password, the SMTP credentials and `PAN_ENCRYPTION_KEY` in your deployment secret store. Use database-backed sessions to support device revocation.

Set `MAIL_MAILER=smtp` and the corresponding host, port, security scheme and account in `.env` to deliver password reset emails. Keep `MAIL_MAILER=log` only for development. Set `QUEUE_CONNECTION=database` or configure the approved Redis instance for the worker.

Build assets with `npm ci && npm run build`. Deploy the generated `public/build` directory with the release. Point your web server document root at `public/` and keep the rest of the release outside the document root. Set write permissions for the application user on `bootstrap/cache` and `storage`. Create the public media symlink with `php artisan storage:link`. The private disk is `storage/app/private`.

Run `php artisan migrate --force` with the migration database account. The audit migration needs MySQL's trigger privileges. Run `php artisan firmflow:initialize` interactively once on the empty database. Then run `php artisan config:cache`, `php artisan route:cache` and `php artisan view:cache`.

Use your process manager to launch `php artisan queue:work`. Add `php artisan schedule:run` to the system scheduler once per minute. The financial-year command appears in `php artisan schedule:list`.

The `/up` endpoint verifies framework startup. The `/healthz` endpoint checks the database, public and private disks, and configured Redis and SMTP.

## Release and verification

Use `composer install --no-dev --optimize-autoloader --no-interaction` when building the production release. Keep application storage, backups and deployment secrets in persistent locations outside `public/`. Keep the database and its administrative endpoints on a private network. Configure the database account used by web workers and queues independently from the account that runs migrations.

Configure the web server to send application paths to Laravel's public `index.php`. A typical Nginx PHP-FPM site includes these routes. Set the document root and PHP-FPM socket for your hosts.

```nginx
root /srv/firmflow/current/public;
index index.php;
client_max_body_size 55m;

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
location = /index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $realpath_root/index.php;
    fastcgi_pass unix:/run/php/php8.4-fpm.sock;
}
location ~ \.php$ { return 404; }
location ~ /\. { deny all; }
```

Set PHP's upload and request size limits to accommodate the largest enabled task or client import. Terminate HTTPS at the web server or approved ingress. Verify the application URL and secure cookies through that ingress.

Run `php artisan queue:restart` after switching the release. Confirm `/healthz` returns HTTP 200 and sign in to verify dashboard counts, client creation, task creation and your configured SMTP delivery. API clients can retrieve discovery JSON with `Accept: application/json` on `/`. The interactive specification is at `/api/docs/` and `/api/redoc/`.

Follow the [backup and rollback runbook](ROLLBACK_PLAN.md) before switching production traffic.

## Instance administration

The signed-in `/admin` console manages instance-wide periodic jobs and operator groups. Set `FIRMFLOW_OPERATIONS_ADMINS` to a comma-separated list of platform supervisor user IDs. These accounts must also have the system staff and superuser flags set by `firmflow:initialize`. The current account ID is available as `user.id` in `/api/v1/auth/me/`.

To delegate schedule access, set `FIRMFLOW_OPERATIONS_DELEGATES` to the approved user IDs and add those users to an operator group. Each group grants schedule viewing, editing, or both. Removing a user from the deployment list or the group revokes that access. Refresh the config cache after editing the lists.

The scheduler runs the six built-in FirmFlow jobs. An operator can disable a job or set a cron, whole-minute interval, one-off, or solar schedule. Set the IANA time zone on each override. The default schedule comes from the application configuration until a job is saved in the console. Keep `schedule:run` running every minute in the deployment environment.
