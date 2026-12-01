# API documentation

The route inventory comes from e83a265. All 165 operations in the source-generated OpenAPI document matched Laravel routes. The original schema generator reported incomplete descriptions and fallback types for some responses. A side-by-side run matched HTTP status, response type and available field names for 33 authenticated reads. Broader response contract testing remains open for write requests and error scenarios.

The published schema is available at `/api/schema/` with interactive views at `/api/docs/` and `/api/redoc/`. Use `Accept: application/json` on `/` for discovery, or open that path in your browser for the application. Sign in before using authenticated operations in Swagger.

DRF uses session cookies and CSRF, plus a paginated envelope with count, total_pages, current_page, page_size, next, previous and results. The default page size is 25 with a maximum of 500. File downloads retain authentication and attachment headers.

## Baseline routes

| Path | Methods | Source handler |
| --- | --- | --- |
| `/` | GET | RootApiView |
| `/api/docs/` | GET | SpectacularSwaggerView |
| `/api/redoc/` | GET | SpectacularRedocView |
| `/api/schema/` | GET | SpectacularAPIView |
| `/api/v1/accounts/` | GET | APIRootView |
| `/api/v1/accounts/branches/` | GET | BranchViewSet |
| `/api/v1/accounts/branches/{id}/` | GET | BranchViewSet |
| `/api/v1/accounts/firm/` | GET, PATCH | FirmSettingsView |
| `/api/v1/accounts/firm/logo/` | POST, DELETE | FirmLogoView |
| `/api/v1/accounts/users/` | GET, POST | UserViewSet |
| `/api/v1/accounts/users/mentionable/` | GET | UserViewSet |
| `/api/v1/accounts/users/{id}/` | GET, PATCH | UserViewSet |
| `/api/v1/accounts/users/{id}/move_tasks/` | POST | UserViewSet |
| `/api/v1/accounts/users/{id}/set_temporary_password/` | POST | UserViewSet |
| `/api/v1/auth/change_password/` | POST | ChangePasswordView |
| `/api/v1/auth/login/` | POST | LoginView |
| `/api/v1/auth/logout/` | POST | LogoutView |
| `/api/v1/auth/logout_others/` | POST | LogoutOthersView |
| `/api/v1/auth/me/` | GET | CurrentUserView |
| `/api/v1/auth/password_reset/` | POST | PasswordResetRequestView |
| `/api/v1/auth/password_reset/confirm/` | POST | PasswordResetConfirmView |
| `/api/v1/auth/profile/` | GET, PATCH | ProfileView |
| `/api/v1/bulk/` | GET | APIRootView |
| `/api/v1/bulk/batches/` | GET, POST | BulkBatchViewSet |
| `/api/v1/bulk/batches/{id}/` | GET, PUT, PATCH, DELETE | BulkBatchViewSet |
| `/api/v1/bulk/batches/{id}/commit/` | POST | BulkBatchViewSet |
| `/api/v1/bulk/batches/{id}/preview/` | POST | BulkBatchViewSet |
| `/api/v1/bulk/batches/{id}/run_detail/` | GET | BulkBatchViewSet |
| `/api/v1/clients/` | GET | APIRootView |
| `/api/v1/clients/contacts/` | GET, POST | ClientContactViewSet |
| `/api/v1/clients/contacts/{id}/` | GET, PUT, PATCH, DELETE | ClientContactViewSet |
| `/api/v1/clients/download_template/` | GET | ClientViewSet |
| `/api/v1/clients/groups/` | GET, POST | ClientGroupViewSet |
| `/api/v1/clients/groups/{id}/` | GET, PUT, PATCH, DELETE | ClientGroupViewSet |
| `/api/v1/clients/import_spreadsheet/` | POST | ClientViewSet |
| `/api/v1/clients/{id}/` | GET, PUT, PATCH, DELETE | ClientViewSet |
| `/api/v1/clients/{id}/reveal_pan/` | POST | ClientViewSet |
| `/api/v1/clients/{id}/summary/` | GET | ClientViewSet |
| `/api/v1/notifications/` | GET | APIRootView |
| `/api/v1/notifications/mark_all_read/` | POST | NotificationViewSet |
| `/api/v1/notifications/unread_count/` | GET | NotificationViewSet |
| `/api/v1/notifications/{id}/` | GET | NotificationViewSet |
| `/api/v1/notifications/{id}/mark_read/` | POST | NotificationViewSet |
| `/api/v1/periods/` | GET | APIRootView |
| `/api/v1/periods/financial-years/` | GET | FinancialYearViewSet |
| `/api/v1/periods/financial-years/{id}/` | GET | FinancialYearViewSet |
| `/api/v1/periods/periods/` | GET | PeriodViewSet |
| `/api/v1/periods/periods/suggest/` | GET | PeriodViewSet |
| `/api/v1/periods/periods/{id}/` | GET | PeriodViewSet |
| `/api/v1/reports/activity/` | GET | TaskActivityReportView |
| `/api/v1/reports/assignment-changes/` | GET | AssignmentChangesReportView |
| `/api/v1/reports/audit-log/` | GET | AuditLogView |
| `/api/v1/reports/clients/` | GET | ClientWiseReportView |
| `/api/v1/reports/dashboard/my/` | GET | MyDashboardStatsView |
| `/api/v1/reports/dashboard/office/` | GET | OfficeDashboardStatsView |
| `/api/v1/reports/deleted/` | GET | DeletedTasksReportView |
| `/api/v1/reports/employees/` | GET | EmployeeReportView |
| `/api/v1/reports/inactive-staff-tasks/` | GET | InactiveStaffTasksReportView |
| `/api/v1/reports/issues/` | GET | IssuesReportView |
| `/api/v1/reports/performers/` | GET | PerformersReportView |
| `/api/v1/reports/service-staff/` | GET | ServiceStaffGridView |
| `/api/v1/reports/task-types/` | GET | TaskTypeWiseReportView |
| `/api/v1/reports/timelogs/` | GET | TimeLogReportView |
| `/api/v1/services/` | GET | APIRootView |
| `/api/v1/services/categories/` | GET, POST | ServiceCategoryViewSet |
| `/api/v1/services/categories/{id}/` | GET, PUT, PATCH, DELETE | ServiceCategoryViewSet |
| `/api/v1/services/compliance-calendar/` | GET, POST | ComplianceEventViewSet |
| `/api/v1/services/compliance-calendar/{id}/` | GET, PUT, PATCH, DELETE | ComplianceEventViewSet |
| `/api/v1/services/issue-labels/` | GET, POST | PendingIssueLabelViewSet |
| `/api/v1/services/issue-labels/{id}/` | GET, PUT, PATCH, DELETE | PendingIssueLabelViewSet |
| `/api/v1/services/milestones/` | GET, POST | MilestoneViewSet |
| `/api/v1/services/milestones/{id}/` | GET, PUT, PATCH, DELETE | MilestoneViewSet |
| `/api/v1/services/services/` | GET, POST | ServiceViewSet |
| `/api/v1/services/services/{id}/` | GET, PUT, PATCH, DELETE | ServiceViewSet |
| `/api/v1/services/task-types/` | GET, POST | TaskTypeViewSet |
| `/api/v1/services/task-types/flat_list/` | GET | TaskTypeViewSet |
| `/api/v1/services/task-types/{id}/` | GET, PUT, PATCH, DELETE | TaskTypeViewSet |
| `/api/v1/services/task-types/{id}/reorder_milestones/` | POST | TaskTypeViewSet |
| `/api/v1/services/task-types/{id}/reorder_todos/` | POST | TaskTypeViewSet |
| `/api/v1/services/todo-templates/` | GET, POST | TaskTypeTodoTemplateViewSet |
| `/api/v1/services/todo-templates/{id}/` | GET, PUT, PATCH, DELETE | TaskTypeTodoTemplateViewSet |
| `/api/v1/tasks/` | GET | APIRootView |
| `/api/v1/tasks/bulk_action/` | POST | TaskViewSet |
| `/api/v1/tasks/bulk_shift_due_date/` | POST | TaskViewSet |
| `/api/v1/tasks/download_template/` | GET | TaskViewSet |
| `/api/v1/tasks/export/` | GET | TaskViewSet |
| `/api/v1/tasks/import_spreadsheet/` | POST | TaskViewSet |
| `/api/v1/tasks/personal-todos/` | GET, POST | PersonalTodoViewSet |
| `/api/v1/tasks/personal-todos/{id}/` | GET, PUT, PATCH, DELETE | PersonalTodoViewSet |
| `/api/v1/tasks/sticky-notes/` | GET, POST | StickyNoteViewSet |
| `/api/v1/tasks/sticky-notes/{id}/` | GET, PUT, PATCH, DELETE | StickyNoteViewSet |
| `/api/v1/tasks/time-logs/` | GET | TaskTimeLogViewSet |
| `/api/v1/tasks/time-logs/{id}/` | GET, PATCH, DELETE | TaskTimeLogViewSet |
| `/api/v1/tasks/{id}/` | GET, PATCH, DELETE | TaskViewSet |
| `/api/v1/tasks/{id}/add_comment/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/add_member/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/attachments/{attachment}/download/` | GET | TaskViewSet |
| `/api/v1/tasks/{id}/change_status/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/delete_attachment/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/log_time/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/pickup/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/raise_issue/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/reassign/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/remove_member/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/resolve_issue/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/tick_milestone/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/toggle_todo/` | POST | TaskViewSet |
| `/api/v1/tasks/{id}/upload_attachment/` | POST | TaskViewSet |
| `/healthz` | GET | HealthCheckView |
| `/healthz/` | GET | HealthCheckView |
