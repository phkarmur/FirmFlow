# FirmFlow migration verification

Verified on PHP 8.4 and MySQL 8.4 using disposable databases and synthetic records. All 12 application suites passed from the promoted workspace. The standalone installer initialized one practice owner, a branch, financial periods, starter services and the compliance calendar. The client and task directories started empty.

## Feature checks

| Area | Sandbox result |
| --- | --- |
| Sign-in and profile | CSRF protection, role checks, session revocation, password changes and one-use reset links passed. Reset messages went to a local mail sink. |
| Practice and client work | Dashboard, notifications, to-dos, sticky notes, period suggestions, client registration, groups, contacts, encrypted PAN reveal and access controls passed. |
| Tasks | List and Kanban, due-date suggestions, assignment, editing, stale-version conflicts, comments, mentions, membership, checklists, milestones, issue resolution, completion, reopening, time logs and private attachments passed. |
| Bulk operations | Task selection, priority changes, reassignments, deletion, statutory deadline shifts, batch previews, commits, scheduled execution and duplicate prevention passed. |
| Spreadsheets | Client CSV, XLSX and XLS imports, task CSV import, CSV and Excel task exports, templates and malformed-file handling passed. |
| Catalog and operations | Service hierarchy, reorder controls, compliance dates, firm settings, team permissions, staff handover, logo handling and delegated operations passed. |
| Reports and recurring jobs | All 12 reports, seven CSV exports, both dashboard APIs, financial-period extension, reminders, digest delivery to the mail sink and notification cleanup passed. Cron, interval, clocked and solar schedules were exercised. |
| Recovery | Backup retention, checksum verification, recovery into an empty database, both media directories, restored audit triggers and rejection of corrupt archives passed. |

## Layout and accessibility

Chrome compared 26 main and secondary screens with reference records at 1920×1080, 390 px and 320 px. The checks covered heading positions, rendered typography, page overflow, duplicate IDs and control labels. All three sizes passed the document overflow, duplicate ID and visible control label checks. Chrome also exercised keyboard navigation, dialog focus and dismissal, task tabs and the mobile drawer. The mobile print view reflows within the viewport. Wide data tables scroll inside their containers.

The migration retains the existing design and makes small accessibility changes to contrast, keyboard focus and mobile Profile access. The scoped checks used WCAG 2.2 as the reference. A formal conformance audit and tests on the eventual hosting provider are outside these sandbox results. [W3C WCAG 2.2](https://www.w3.org/TR/WCAG22/)

## API comparisons

Compared 62 authenticated GET requests on matching sandbox records. The response bodies matched for 60 after normalizing the sandbox origin. The current-session response used its own CSRF token. The audit report returned the same row count and fields with a different ordering on seeded records. The application records new audit events at microsecond precision. The functional suites covered uploads, writes, permission checks and the detail endpoints where the comparison fixture lacked records.
