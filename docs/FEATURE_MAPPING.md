# Feature mapping

| Source module | Existing workflows | Laravel destination |
| --- | --- | --- |
| common | Backend health, API landing, request IDs, structured events, pagination, tenant-local dates, append-only audit, PAN protection, public and private storage, backup and restore | Health and API controllers, middleware, domain helpers, audit model and database triggers, configured disks and operator commands |
| accounts | Firms and branding, branches, users, role controls, staff task permissions, team mentions, temporary passwords, task reassignment on staff departure, profile and notification preferences | Eloquent firm, branch and user relationships, policies and gates, account services and team, settings and profile Blade screens |
| auth | Login, logout, current user, required password change, password reset and other-session revocation | Laravel sessions, protected reset and change flows, legacy hash verifier and migration rehash, auth routes and Blade screens |
| clients | Clients, contacts and groups, staff-scoped search, filings and identifiers, PAN encryption and audited reveal, spreadsheet template and import | Tenant-scoped models and policies, validation and importer, Clients workbench and matching API |
| services | Service hierarchy, task types, due-date rules, milestones, checklists, issue labels, safe delete, sorting, compliance events and seeded catalog | Eloquent relationships, services for ordering and calendar resolution, service editor and calendar Blade components |
| periods | Firm-specific year and assessment labels, month/quarter/year periods, suggestions and automatic extension | Financial year and period models, date calculators, lookup API and scheduled generation |
| tasks | List and Kanban, unassigned pool, pickup, reassignment, access rules, state transitions, blockers, checklists, milestones, comments and mentions, attachments, time logs, soft deletion, billing state, personal todos and sticky notes | Task models, policies and transactional workflows, dashboard widgets, task board and detail Blade UI, compatible API |
| task imports | XLSX upload, validation, date parsing, idempotency and template download | Spreadsheet service with audited transactional writes and compatible endpoints |
| bulk | Batch CRUD and scheduling, preview, commit, run history, item results and idempotency | Batch and run models, service, scheduler, batches Blade screen and API |
| notifications | In-app inbox, counts and read marks, preferences, task links, event email, daily digest, reminders and cleanup | Notification records and deliveries, queue after commit, scheduled jobs, navigation popover and API |
| reports | Office and personal dashboards, employee, time logs, inactive staff, client, task type, activity, deleted, assignment, service/staff, issues, performers and audit reports | Scoped Eloquent query services, Blade dashboards and reporting, v1 endpoints with reference-result tests |
| administration and operations | Django administration, OpenAPI and docs, health, backup retention, restore verification and proxy setup | Laravel instance operator groups and schedule editor, OpenAPI docs, backup and isolated recovery commands and web-server configuration |

The migration checklist records the module checks, API coverage and remaining parity work. The source includes an unreferenced PDF digest helper. Both scheduled digest flows send email summaries.
