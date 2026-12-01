# Migration plan

1. Pin and inspect the approved source. Inventory model tables and API routes, map UI and operations, and run the source test suite in isolated storage.
2. Initialize Laravel 13 with compatible PHP, Vite and MySQL 8.4. Establish locked dependencies, target database configuration, disposable test database support and CI commands.
3. Implement the common helpers and audit. Add accounts, authentication, permissions and the shared Blade layout. Keep the staff and tenant boundaries testable before adding data modules.
4. Implement customers, the service tree and financial years. Build tasks and collaboration on those dependencies. Complete bulk jobs, notification dispatch, dashboards and reporting.
5. Verify API compatibility, background schedules, files and email. Compare source and destination behavior using equivalent fixtures and preserve statuses, serialized fields, permissions and state effects.
6. Provision an empty MySQL schema. Initialize the firm, owner and default branch, seed the starter catalog and calendar, and verify a fresh sign-in and first-use workflows.
7. Test deployment, backup and rollback on disposable instances. Record commands, operational requirements and cutover limitations before rollout.

For each module, inspect its normal invocation and edge cases, implement schema, logic, routes and UI, run target tests and compare with the source, then record the evidence in [Migration progress](MIGRATION_PROGRESS.md). MySQL is required for engine-specific guarantees such as trigger enforcement and generated uniqueness. 
