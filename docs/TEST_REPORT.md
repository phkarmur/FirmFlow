# Migration test report

## Django baseline

On 2026-11-26, Django 5.1.15 ran all 144 tests at FirmFlow commit e83a265 and passed. The command was `python -B ../FirmFlow/backend/manage.py test apps --verbosity 1`. It used an in-memory SQLite test database, temporary public and private storage, an in-memory Celery broker and mock email. The first attempt surfaced storage writes into the read-only checkout. The isolated rerun passed and kept the source untouched.

On 2026-12-01, all 144 Django tests passed again using isolated SQLite and media directories.

## Laravel verification

| Scope | Verification |
| --- | --- |
| Foundation on MySQL 8.4.13 | 2 tests, 10 assertions, passed |
| Foundation on SQLite | 1 test passed, 1 MySQL-only test skipped |
| Foundation and shared infrastructure on MySQL 8.4.13 | 7 tests, 54 assertions, passed |
| Foundation and shared infrastructure on SQLite | 6 tests, 51 assertions, 1 MySQL-only test skipped |
| Account checkpoint on MySQL 8.4.13 | 18 tests, 171 assertions, passed |
| Account checkpoint on SQLite | 17 tests, 168 assertions, 1 MySQL-only test skipped |
| Shared Blade theme checkpoint on MySQL 8.4.13 | 18 tests, 178 assertions, passed |
| Client checkpoint on MySQL 8.4.13 | 21 tests, 255 assertions, passed |
| Focused Client suite on SQLite | 3 tests, 77 assertions, passed |
| Service catalog and compliance calendar checkpoint on MySQL 8.4.13 | 24 tests, 299 assertions, passed |
| Financial year and clean-install checkpoint on MySQL 8.4.13 | 27 tests, 334 assertions, passed |
| Tasks and cross-module checkpoint on MySQL 8.4.13 | 30 tests, 418 assertions, passed |
| Full Laravel suite on MySQL 8.4.13 | 36 tests and 632 assertions passed |
| Full portable suite on SQLite | 35 tests and 629 assertions passed. One MySQL-specific test skipped |
| Isolated Chrome | Dashboard, reports, sign-in, client creation, task creation and detail dialogs, task tabs, keyboard column sizing, bulk priority, inline mentions, recurring batch client picker, legacy task links, Kanban, Swagger, ReDoc and keyboard menu dismissal at 1366px and 390px |
| Task workspace layout | Local Chrome at 1920×1080 and 390×844. The desktop create dialog measured 672×638 CSS pixels and fit without scrolling. Sandbox writes verified create and Kanban status changes |
| Dashboard controls | Chrome measured Office, My Work, Financial year and Apply at 36 CSS pixels with identical top coordinates at 1920×1080. Financial-year submission and scope switching passed. The controls wrapped without horizontal overflow at 390px |
| OpenAPI route coverage | 165 HTTP operations recognized by the Laravel router |
| Domain schema inventory | All 36 source application tables and their column names found in MySQL. The `tasks_task` table has one additional generated column for uniqueness |
| Clients and Service Catalogue write comparison | Normalized status and response comparison passed on 16 Clients and 17 Service Catalogue scenarios |
| Source and target live read comparison | Status, response type and available field names matched on the 33 endpoints checked |
| Added source and target scenarios | 12 Team, 15 recurring batches, 52 tasks and personal workspace, 37 authentication, notifications, periods and staff scope, and 13 reports including one CSV export |
| Added browser checks | Team creation and handover, batch editor and run history, profile password form, instance administration, Settings switches, task drag-and-drop and print-to-PDF at desktop and mobile widths |
| Static analysis | PHPStan 2.3.7 level 0 passed for application code, routes and database files. All 142 compiled Blade templates passed PHP syntax checks |
| Sandbox recovery | Verified default retention, a read-only checksum check, isolated recovery of MySQL and both media disks, and rejection of corrupt archives and populated destinations |
| MySQL migration retry | Reproduced 1419 and the original table-exists error. Verified retry with one existing trigger and audit record, then checked both append-only triggers |
| Laravel Pint and Vite production build | Passed |

Composer validated the dependency manifests and reported the missing optional license declaration. The source does not contain a project license.

For a dedicated MySQL schema named `firmflow_test`, run `DB_CONNECTION=mysql DB_DATABASE=firmflow_test vendor/bin/phpunit` with its connection settings (host or socket, username and password) in the environment. The suite refreshes its database.
