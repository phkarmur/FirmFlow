# Database mapping

FirmFlow source at e83a265. The inventory below comes from the Django model registry, including implicit membership tables. The table names identify equivalent records on MySQL. The target starts with an empty database.

- Map PostgreSQL UUIDs to canonical lower-case CHAR(36), including foreign keys and UUIDs embedded as strings in audit records. Use auto-incrementing bigint keys for the source bigint entities.
- Use InnoDB and utf8mb4 with an explicit case-sensitive, accent-sensitive, no-pad collation on application data. Use explicit case-insensitive lookups where the source uses iexact, icontains or search filters.
- Use JSON for JSONB, decimal with the original precision and scale, and UTC DATETIME(6) for source timestamps. Keep dates independent of timezone and compute “today” in each firm’s timezone.
- Implement the active-task uniqueness rule with a generated nullable period key. NULL periods and deleted tasks must stay outside the unique constraint.
- Preserve application delete semantics. Django distinguishes CASCADE, SET_NULL and PROTECT in its deletion collector. Mirror the intended behavior in MySQL and test paths that cross multiple references.
- Recreate database-level audit UPDATE and DELETE protection using MySQL triggers. Audit entity and actor IDs are historical values that can outlive their records.
- Preserve encrypted PAN values, their masked display and the keyed blind index. Store paths and file contents through their respective public and private storage channels.
- Preserve Django groups, permission assignments and admin history where relevant. Treat legacy framework sessions and scheduler runtime state as operational data and document their cutover behavior.

## Source tables

| Table | Primary key | Foreign keys and deletion policy | Unique keys and explicit indexes |
| --- | --- | --- | --- |
| `accounts_auththrottle` | `id` BigAutoField | — | index kind, index key, index ip, index created_at, index (kind, key, created_at), index (kind, ip, created_at) |
| `accounts_branch` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE) | unique (firm, code), index created_at |
| `accounts_firm` | `id` UUIDField | — | index created_at |
| `accounts_user` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE) | unique email, index system_role |
| `accounts_user_groups` | `id` BigAutoField | `user_id` → `accounts_user` (CASCADE), `group_id` → `auth_group` (CASCADE) | unique (user, group) |
| `accounts_user_user_permissions` | `id` BigAutoField | `user_id` → `accounts_user` (CASCADE), `permission_id` → `auth_permission` (CASCADE) | unique (user, permission) |
| `accounts_userbranch` | `id` UUIDField | `user_id` → `accounts_user` (CASCADE), `branch_id` → `accounts_branch` (CASCADE) | unique (user, branch), index created_at |
| `django_admin_log` | `id` AutoField | `user_id` → `accounts_user` (CASCADE), `content_type_id` → `django_content_type` (SET_NULL) | — |
| `auth_group` | `id` AutoField | — | unique name |
| `auth_group_permissions` | `id` AutoField | `group_id` → `auth_group` (CASCADE), `permission_id` → `auth_permission` (CASCADE) | unique (group, permission) |
| `auth_permission` | `id` AutoField | `content_type_id` → `django_content_type` (CASCADE) | unique (content_type, codename) |
| `bulk_bulkbatch` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE), `branch_id` → `accounts_branch` (CASCADE), `task_type_id` → `services_tasktype` (CASCADE), `default_assigned_user_id` → `accounts_user` (SET_NULL), `default_leader_user_id` → `accounts_user` (SET_NULL), `default_manager_user_id` → `accounts_user` (SET_NULL), `created_by_id` → `accounts_user` (SET_NULL) | index created_at |
| `bulk_bulkbatchrun` | `id` UUIDField | `batch_id` → `bulk_bulkbatch` (CASCADE), `fy_id` → `periods_financialyear` (CASCADE), `period_id` → `periods_period` (CASCADE), `run_by_id` → `accounts_user` (SET_NULL) | index created_at |
| `bulk_bulkbatchrunitem` | `id` UUIDField | `run_id` → `bulk_bulkbatchrun` (CASCADE), `client_id` → `clients_client` (CASCADE), `task_id` → `tasks_task` (SET_NULL) | index created_at |
| `clients_client` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE), `client_group_id` → `clients_clientgroup` (SET_NULL) | index created_at, index name, index pan_masked, index pan_hash, index gstin, index (firm, name), index (firm, pan_masked), index (firm, gstin) |
| `clients_clientcontact` | `id` UUIDField | `client_id` → `clients_client` (CASCADE) | index created_at |
| `clients_clientgroup` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE) | unique (firm, name), index created_at |
| `common_auditlog` | `id` UUIDField | — | index firm_id, index actor_user_id, index action, index entity_type, index entity_id, index created_at, index (firm_id, created_at), index (entity_type, entity_id) |
| `django_content_type` | `id` AutoField | — | unique (app_label, model) |
| `django_celery_beat_clockedschedule` | `id` AutoField | — | — |
| `django_celery_beat_crontabschedule` | `id` AutoField | — | — |
| `django_celery_beat_intervalschedule` | `id` AutoField | — | — |
| `django_celery_beat_periodictask` | `id` AutoField | `interval_id` → `django_celery_beat_intervalschedule` (CASCADE), `crontab_id` → `django_celery_beat_crontabschedule` (CASCADE), `solar_id` → `django_celery_beat_solarschedule` (CASCADE), `clocked_id` → `django_celery_beat_clockedschedule` (CASCADE) | unique name |
| `django_celery_beat_periodictasks` | `ident` SmallIntegerField | — | — |
| `django_celery_beat_solarschedule` | `id` AutoField | — | unique (event, latitude, longitude) |
| `notifications_notification` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE), `user_id` → `accounts_user` (CASCADE), `task_id` → `tasks_task` (CASCADE) | index created_at, index kind, index is_read, index (user, is_read, -created_at) |
| `notifications_notificationpreference` | `id` UUIDField | `user_id` → `accounts_user` (CASCADE) | unique user_id, index created_at |
| `periods_financialyear` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE) | unique (firm, label), index created_at |
| `periods_period` | `id` UUIDField | `fy_id` → `periods_financialyear` (CASCADE) | unique (fy, kind, sequence), index created_at, index kind |
| `services_complianceevent` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE) | unique (firm, code), index created_at |
| `services_milestone` | `id` UUIDField | `task_type_id` → `services_tasktype` (CASCADE) | index created_at |
| `services_pendingissuelabel` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE) | unique (firm, name), index created_at |
| `services_service` | `id` UUIDField | `category_id` → `services_servicecategory` (CASCADE) | unique (category, name), index created_at |
| `services_servicecategory` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE) | unique (firm, name), index created_at |
| `services_tasktype` | `id` UUIDField | `service_id` → `services_service` (CASCADE) | unique (service, name), index created_at |
| `services_tasktypetodotemplate` | `id` UUIDField | `task_type_id` → `services_tasktype` (CASCADE) | index created_at |
| `django_session` | `session_key` CharField | — | index expire_date |
| `tasks_personaltodo` | `id` UUIDField | `user_id` → `accounts_user` (CASCADE) | index created_at |
| `tasks_stickynote` | `id` UUIDField | `user_id` → `accounts_user` (CASCADE) | index created_at |
| `tasks_task` | `id` UUIDField | `firm_id` → `accounts_firm` (CASCADE), `branch_id` → `accounts_branch` (CASCADE), `client_id` → `clients_client` (PROTECT), `task_type_id` → `services_tasktype` (PROTECT), `fy_id` → `periods_financialyear` (PROTECT), `period_id` → `periods_period` (PROTECT), `completed_by_id` → `accounts_user` (SET_NULL), `assigned_user_id` → `accounts_user` (SET_NULL), `leader_user_id` → `accounts_user` (SET_NULL), `manager_user_id` → `accounts_user` (SET_NULL), `created_by_id` → `accounts_user` (SET_NULL), `deleted_by_id` → `accounts_user` (SET_NULL) | unique task_number, index created_at, index title, index status, index priority, index due_date, index (firm, status, due_date), index (firm, assigned_user, status), index (firm, client, status), unique_client_task_period |
| `tasks_taskassignmentlog` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `old_user_id` → `accounts_user` (SET_NULL), `new_user_id` → `accounts_user` (SET_NULL), `changed_by_id` → `accounts_user` (SET_NULL) | index created_at |
| `tasks_taskattachment` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `uploaded_by_id` → `accounts_user` (SET_NULL) | index created_at |
| `tasks_taskcomment` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `user_id` → `accounts_user` (SET_NULL) | index created_at |
| `tasks_taskissue` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `label_id` → `services_pendingissuelabel` (PROTECT), `raised_by_id` → `accounts_user` (SET_NULL), `resolved_by_id` → `accounts_user` (SET_NULL) | index created_at, index status |
| `tasks_taskmember` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `user_id` → `accounts_user` (CASCADE), `added_by_id` → `accounts_user` (SET_NULL) | unique (task, user), index created_at |
| `tasks_taskmilestoneprogress` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `milestone_id` → `services_milestone` (PROTECT), `done_by_id` → `accounts_user` (SET_NULL) | unique (task, milestone), index created_at |
| `tasks_tasksequence` | `id` BigAutoField | `firm_id` → `accounts_firm` (CASCADE) | unique (firm, year) |
| `tasks_taskstatuslog` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `changed_by_id` → `accounts_user` (SET_NULL) | index created_at |
| `tasks_tasktimelog` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `user_id` → `accounts_user` (CASCADE) | index created_at, index work_date |
| `tasks_tasktodo` | `id` UUIDField | `task_id` → `tasks_task` (CASCADE), `done_by_id` → `accounts_user` (SET_NULL) | index created_at |
