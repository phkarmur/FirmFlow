# Source codebase analysis

The baseline is the clean FirmFlow checkout at e83a265c7012d10d00e467c04a654148165507ef. The application manages Indian CA and CS practice operations. Source behavior comes from Django views, serializers, permissions, services and migrations, plus the React routes and their calls into the API. The source specification distinguishes implemented workflows from future work such as client portals and invoicing.

## Tracked files

The source commit contains 12,438 tracked files. Of these, 12,124 are frontend dependencies. The active migration scope is 142 files across Python application code (64), React and CSS source (30), Django migrations (16), legacy test files (13), and runtime, build and deployment configuration (19). Four existing docs inform the port. Package markers, bytecode and generated output do not require direct conversion. Source databases and media are data-transfer inputs.

## Architecture and contracts

- Django 5.1 and Django REST Framework 3.15 use PostgreSQL 16 in deployment and SQLite for local development. The models live in accounts, clients, services, periods, tasks, bulk, notifications and common. Reports query those models directly.
- React 18, TypeScript, Tailwind and Vite provide the UI. The authenticated shell includes a responsive navigation drawer, notification popover and resizable table columns. Login, password reset and mandatory password change are the guest and recovery flows.
- The Django session guard serves the React application and API. Authentication uses CSRF, Argon2 with PBKDF2 fallbacks, account and IP lockout, email reset, fixed-duration sessions and revocation. Roles are superadmin, admin and staff. Branch, firm and task assignments or memberships affect access. The source also exposes Django admin.
- Django model indexes and relations are listed in [Database mapping](DATABASE_MAPPING.md). The task index filters deleted and non-period tasks out of uniqueness. The audit trigger is enforced on PostgreSQL. The automated baseline uses SQLite, so PostgreSQL-specific semantics need their own checks.
- The API uses route-specific permission classes and serializers. File downloads are streamed after permission checks. Versioned routes and the pagination envelope are listed in [API documentation](API_DOCUMENTATION.md).
- Database modifications live in views and individual service or importer classes. Task, bulk, notification and audit operations have transaction boundaries, with notifications dispatched after commit where applicable.
- Celery and Redis run background email, bulk jobs and periodic actions. The default Asia/Kolkata schedule is 00:30 financial year rollover, 01:00 bulk batches, 01:30 optional backup, 07:00 digest, 08:00 reminders and Sunday 03:00 stale notification cleanup.
- SMTP delivers password resets, task notifications, reminders and digests. Local development uses a console backend or Mailpit. openpyxl handles spreadsheet imports and templates. ReportLab generates digest PDFs. Pillow validates firm logos.
- Public storage serves firm logos. Private storage contains task files, stored under year and month and downloaded using task-level access checks. Backups combine the database, both storage roots and a manifest, while the encryption key is managed separately.

## Configuration and baseline findings

Source environment configuration covers application secret, debug, allowed hosts, database connection, media roots, CORS/CSRF origins, broker and results connections, SMTP, frontend origin, PAN encryption key, logging, session duration, lockouts, password reset lifetime, trusted proxy, secure cookies, HSTS and backup retention. Target names and production values will be documented as the corresponding modules are verified.

The source tree tracks local configuration, example data, uploads and generated dependencies. Those artifacts are excluded from the Laravel project. The migration starts with a fresh MySQL database and media directories, using the Laravel starter catalogue and a newly provisioned owner.

The Django suite passed 144 tests using in-memory SQLite and isolated public and private storage directories. Docker is installed as a CLI on the development host and its daemon was unavailable at baseline. This result establishes the existing application's behavior where the suite covers it.

## Migration re-audit, 2026-12-01

The pinned Django checkout and Laravel were reviewed across their route definitions, domain schema, browser entry points, and operational workflows. All 165 HTTP operations published by the source OpenAPI document resolve to Laravel routes. All 36 source domain tables and their column names are present in the migrated MySQL schema, with an additional generated `tasks_task.active_period_id` column for uniqueness. Laravel uses its own infrastructure tables. Route matching and column inventories cover structure. Response contracts, constraints and behavior are covered by the focused comparisons and regression tests listed in the [test report](TEST_REPORT.md).

| Area | Outcome |
| --- | --- |
| Dashboard | Fixed the Office financial-year filter so it also scopes the deadline list and its task-list link. My Work links retain assignee scope. The tabs, dropdown and Apply button are aligned above the metrics. Personal to-dos and notes remain user-scoped. |
| Team | Restored role filtering, designation search, per-member task-creation permissions, and dialogs for creation, edits, handover, deactivation, reactivation, and temporary passwords. Comparison covered 12 API scenarios. |
| Bulk & Recurring | Restored batch editor, preview, commit and history dialogs. The commit button is disabled when zero tasks would be created. Valid selected-client lists now save, and selection and schedule errors match the reference cases. |
| Profile | Restored the inline password form and confirmation, while retaining the forced password-change view for temporary passwords. |
| Tasks | Restored task-number copy, completion prerequisites, tab counts, drag-and-drop attachment upload and a permission-scoped print view. Compared 52 task and personal-workspace API scenarios. |
| Settings | Matched staff permission switches and added the dashboard visibility control to each calendar row. Changing and restoring both the date format and calendar visibility passed in isolated Chrome. |
| Framework administration | Implemented Laravel operator groups and a browser editor for cron, interval, clocked and solar schedules. The editor controls the six registered FirmFlow jobs at minute resolution. Instance operators are configured separately from firm roles. |
| Backups | Manual and scheduled backups retain 14 verified archives by default. A CLI command verifies and restores MySQL archives into an empty isolated schema and separate media roots. |
| First-run migration | Reproduced MySQL 1419 and the original retry failure. The pending migration now preserves the existing audit table and creates missing triggers. Both append-only triggers were verified after recovery. |

The focused sandbox comparison added 129 scenarios across Team, recurring batches, tasks, personal workspace, authentication, notifications, periods and reports. Generated IDs and task numbers and unrelated fixture records were normalized where necessary. The check does not establish exact pixel equality, exhaustive API input equivalence, or production SMTP and ingress behavior.
