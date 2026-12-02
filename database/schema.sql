-- FirmFlow tables for an empty MySQL 8.4 schema.

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE `accounts_auththrottle` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `kind` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `key` varchar(254) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `ip` varchar(64) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `auth_throttle_key_window` (`kind`,`key`,`created_at`),
  KEY `auth_throttle_ip_window` (`kind`,`ip`,`created_at`),
  KEY `accounts_auththrottle_kind_index` (`kind`),
  KEY `accounts_auththrottle_key_index` (`key`),
  KEY `accounts_auththrottle_ip_index` (`ip`),
  KEY `accounts_auththrottle_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `accounts_branch` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `code` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `accounts_branch_firm_id_code_unique` (`firm_id`,`code`),
  KEY `accounts_branch_created_at_index` (`created_at`),
  CONSTRAINT `accounts_branch_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `accounts_firm` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `legal_name` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `logo` varchar(100) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `fy_start_month` smallint unsigned NOT NULL DEFAULT '4',
  `timezone` varchar(50) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'Asia/Kolkata',
  `date_format` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'DD-MM-YYYY',
  `long_due_days` int unsigned NOT NULL DEFAULT '30',
  `staff_can_create_task` tinyint(1) NOT NULL DEFAULT '0',
  `staff_can_complete` tinyint(1) NOT NULL DEFAULT '1',
  `allow_pickup` tinyint(1) NOT NULL DEFAULT '1',
  `max_upload_mb` smallint unsigned NOT NULL DEFAULT '25',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `accounts_firm_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `accounts_user` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `email` varchar(254) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `password` varchar(128) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `last_login` datetime(6) DEFAULT NULL,
  `is_superuser` tinyint(1) NOT NULL DEFAULT '0',
  `phone` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `full_name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `designation` varchar(100) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `system_role` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'staff',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_staff` tinyint(1) NOT NULL DEFAULT '0',
  `can_create_tasks` tinyint(1) DEFAULT NULL,
  `hourly_cost` decimal(10,2) DEFAULT NULL,
  `must_change_password` tinyint(1) NOT NULL DEFAULT '0',
  `joined_on` date DEFAULT NULL,
  `left_on` date DEFAULT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `accounts_user_email_unique` (`email`),
  KEY `accounts_user_firm_id_foreign` (`firm_id`),
  KEY `accounts_user_system_role_index` (`system_role`),
  CONSTRAINT `accounts_user_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `accounts_userbranch` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `branch_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `accounts_userbranch_user_id_branch_id_unique` (`user_id`,`branch_id`),
  KEY `accounts_userbranch_branch_id_foreign` (`branch_id`),
  KEY `accounts_userbranch_created_at_index` (`created_at`),
  CONSTRAINT `accounts_userbranch_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `accounts_branch` (`id`) ON DELETE CASCADE,
  CONSTRAINT `accounts_userbranch_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `bulk_bulkbatch` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `branch_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `task_type_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `client_selection` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'all',
  `default_assigned_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `default_leader_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `default_manager_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `schedule` json NOT NULL,
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `bulk_bulkbatch_firm_id_foreign` (`firm_id`),
  KEY `bulk_bulkbatch_branch_id_foreign` (`branch_id`),
  KEY `bulk_bulkbatch_task_type_id_foreign` (`task_type_id`),
  KEY `bulk_bulkbatch_default_assigned_user_id_foreign` (`default_assigned_user_id`),
  KEY `bulk_bulkbatch_default_leader_user_id_foreign` (`default_leader_user_id`),
  KEY `bulk_bulkbatch_default_manager_user_id_foreign` (`default_manager_user_id`),
  KEY `bulk_bulkbatch_created_by_id_foreign` (`created_by_id`),
  KEY `bulk_bulkbatch_created_at_index` (`created_at`),
  CONSTRAINT `bulk_bulkbatch_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `accounts_branch` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bulk_bulkbatch_created_by_id_foreign` FOREIGN KEY (`created_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bulk_bulkbatch_default_assigned_user_id_foreign` FOREIGN KEY (`default_assigned_user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bulk_bulkbatch_default_leader_user_id_foreign` FOREIGN KEY (`default_leader_user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bulk_bulkbatch_default_manager_user_id_foreign` FOREIGN KEY (`default_manager_user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `bulk_bulkbatch_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bulk_bulkbatch_task_type_id_foreign` FOREIGN KEY (`task_type_id`) REFERENCES `services_tasktype` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `bulk_bulkbatchrun` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `batch_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `fy_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `period_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `run_at` datetime(6) NOT NULL,
  `run_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `status` varchar(15) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'preview',
  `created_count` int unsigned NOT NULL DEFAULT '0',
  `skipped_count` int unsigned NOT NULL DEFAULT '0',
  `error_count` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  KEY `bulk_bulkbatchrun_batch_id_foreign` (`batch_id`),
  KEY `bulk_bulkbatchrun_fy_id_foreign` (`fy_id`),
  KEY `bulk_bulkbatchrun_period_id_foreign` (`period_id`),
  KEY `bulk_bulkbatchrun_run_by_id_foreign` (`run_by_id`),
  KEY `bulk_bulkbatchrun_created_at_index` (`created_at`),
  CONSTRAINT `bulk_bulkbatchrun_batch_id_foreign` FOREIGN KEY (`batch_id`) REFERENCES `bulk_bulkbatch` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bulk_bulkbatchrun_fy_id_foreign` FOREIGN KEY (`fy_id`) REFERENCES `periods_financialyear` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bulk_bulkbatchrun_period_id_foreign` FOREIGN KEY (`period_id`) REFERENCES `periods_period` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bulk_bulkbatchrun_run_by_id_foreign` FOREIGN KEY (`run_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `bulk_bulkbatchrunitem` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `run_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `client_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `outcome` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `message` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `bulk_bulkbatchrunitem_run_id_foreign` (`run_id`),
  KEY `bulk_bulkbatchrunitem_client_id_foreign` (`client_id`),
  KEY `bulk_bulkbatchrunitem_task_id_foreign` (`task_id`),
  KEY `bulk_bulkbatchrunitem_created_at_index` (`created_at`),
  CONSTRAINT `bulk_bulkbatchrunitem_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients_client` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bulk_bulkbatchrunitem_run_id_foreign` FOREIGN KEY (`run_id`) REFERENCES `bulk_bulkbatchrun` (`id`) ON DELETE CASCADE,
  CONSTRAINT `bulk_bulkbatchrunitem_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `clients_client` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `client_group_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `name` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `client_type` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'individual',
  `pan_encrypted` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `pan_masked` varchar(12) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `pan_hash` varchar(64) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `gstin` varchar(15) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `tan` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `cin` varchar(21) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `email` varchar(254) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `phone` varchar(25) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `address` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `state_code` varchar(2) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `is_blocked_for_new_tasks` tinyint(1) NOT NULL DEFAULT '0',
  `notes` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `clients_client_client_group_id_foreign` (`client_group_id`),
  KEY `clients_client_firm_id_name_index` (`firm_id`,`name`),
  KEY `clients_client_firm_id_pan_masked_index` (`firm_id`,`pan_masked`),
  KEY `clients_client_firm_id_gstin_index` (`firm_id`,`gstin`),
  KEY `clients_client_name_index` (`name`),
  KEY `clients_client_pan_masked_index` (`pan_masked`),
  KEY `clients_client_pan_hash_index` (`pan_hash`),
  KEY `clients_client_gstin_index` (`gstin`),
  KEY `clients_client_created_at_index` (`created_at`),
  CONSTRAINT `clients_client_client_group_id_foreign` FOREIGN KEY (`client_group_id`) REFERENCES `clients_clientgroup` (`id`) ON DELETE SET NULL,
  CONSTRAINT `clients_client_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `clients_clientcontact` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `client_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `role` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'owner',
  `email` varchar(254) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `phone` varchar(25) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `is_primary` tinyint(1) NOT NULL DEFAULT '0',
  `receives_task_emails` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `clients_clientcontact_client_id_foreign` (`client_id`),
  KEY `clients_clientcontact_created_at_index` (`created_at`),
  CONSTRAINT `clients_clientcontact_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients_client` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `clients_clientgroup` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `clients_clientgroup_firm_id_name_unique` (`firm_id`,`name`),
  KEY `clients_clientgroup_created_at_index` (`created_at`),
  CONSTRAINT `clients_clientgroup_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `common_auditlog` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `actor_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `actor_type` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'user',
  `action` varchar(100) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `entity_type` varchar(100) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `entity_id` varchar(100) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `old_value` json DEFAULT NULL,
  `new_value` json DEFAULT NULL,
  `ip` varchar(45) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `user_agent` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `common_auditlog_firm_id_created_at_index` (`firm_id`,`created_at`),
  KEY `common_auditlog_entity_type_entity_id_index` (`entity_type`,`entity_id`),
  KEY `common_auditlog_firm_id_index` (`firm_id`),
  KEY `common_auditlog_actor_user_id_index` (`actor_user_id`),
  KEY `common_auditlog_action_index` (`action`),
  KEY `common_auditlog_entity_type_index` (`entity_type`),
  KEY `common_auditlog_entity_id_index` (`entity_id`),
  KEY `common_auditlog_created_at_index` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `notifications_notification` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `kind` varchar(30) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `title` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `body` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `read_at` datetime(6) DEFAULT NULL,
  `channels_sent` json NOT NULL,
  `link` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `notifications_notification_firm_id_foreign` (`firm_id`),
  KEY `notifications_notification_task_id_foreign` (`task_id`),
  KEY `notifications_notification_user_id_is_read_created_at_index` (`user_id`,`is_read`,`created_at`),
  KEY `notifications_notification_created_at_index` (`created_at`),
  KEY `notifications_notification_kind_index` (`kind`),
  KEY `notifications_notification_is_read_index` (`is_read`),
  CONSTRAINT `notifications_notification_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notifications_notification_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE,
  CONSTRAINT `notifications_notification_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `notifications_notificationpreference` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `email_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `in_app_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `digest_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `notifications_notificationpreference_user_id_unique` (`user_id`),
  KEY `notifications_notificationpreference_created_at_index` (`created_at`),
  CONSTRAINT `notifications_notificationpreference_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `operations_group_members` (
  `group_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  PRIMARY KEY (`group_id`,`user_id`),
  KEY `operations_group_members_user_id_foreign` (`user_id`),
  CONSTRAINT `operations_group_members_group_id_foreign` FOREIGN KEY (`group_id`) REFERENCES `operations_groups` (`id`) ON DELETE CASCADE,
  CONSTRAINT `operations_group_members_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `operations_groups` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `permissions` json NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `operations_groups_name_unique` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `operations_job_schedules` (
  `job` varchar(60) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `is_enabled` tinyint(1) NOT NULL,
  `type` varchar(12) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `timezone` varchar(64) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `settings` json NOT NULL,
  `last_dispatched_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`job`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `password_reset_tokens` (
  `email` varchar(254) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `token` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `periods_financialyear` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `label` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `periods_financialyear_firm_id_label_unique` (`firm_id`,`label`),
  KEY `periods_financialyear_firm_id_start_date_index` (`firm_id`,`start_date`),
  KEY `periods_financialyear_created_at_index` (`created_at`),
  CONSTRAINT `periods_financialyear_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `periods_period` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `fy_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `kind` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `label` varchar(50) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `start_date` date NOT NULL,
  `end_date` date NOT NULL,
  `sequence` smallint unsigned NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `periods_period_fy_id_kind_sequence_unique` (`fy_id`,`kind`,`sequence`),
  KEY `periods_period_kind_start_date_end_date_index` (`kind`,`start_date`,`end_date`),
  KEY `periods_period_kind_index` (`kind`),
  KEY `periods_period_created_at_index` (`created_at`),
  CONSTRAINT `periods_period_fy_id_foreign` FOREIGN KEY (`fy_id`) REFERENCES `periods_financialyear` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `services_complianceevent` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `code` varchar(30) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `title` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `scope` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `description` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `due_day` smallint unsigned NOT NULL,
  `due_months` json NOT NULL,
  `warn_days` smallint unsigned NOT NULL DEFAULT '2',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `services_complianceevent_firm_id_code_unique` (`firm_id`,`code`),
  KEY `services_complianceevent_created_at_index` (`created_at`),
  CONSTRAINT `services_complianceevent_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `services_milestone` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `task_type_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_terminal` tinyint(1) NOT NULL DEFAULT '0',
  `can_be_completed_by` json NOT NULL,
  `auto_resolve_issue_labels` json NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `services_milestone_task_type_id_foreign` (`task_type_id`),
  KEY `services_milestone_created_at_index` (`created_at`),
  CONSTRAINT `services_milestone_task_type_id_foreign` FOREIGN KEY (`task_type_id`) REFERENCES `services_tasktype` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `services_pendingissuelabel` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(100) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `is_client_side` tinyint(1) NOT NULL DEFAULT '0',
  `blocks_completion` tinyint(1) NOT NULL DEFAULT '1',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `services_pendingissuelabel_firm_id_name_unique` (`firm_id`,`name`),
  KEY `services_pendingissuelabel_created_at_index` (`created_at`),
  CONSTRAINT `services_pendingissuelabel_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `services_service` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `category_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `services_service_category_id_name_unique` (`category_id`,`name`),
  KEY `services_service_created_at_index` (`created_at`),
  CONSTRAINT `services_service_category_id_foreign` FOREIGN KEY (`category_id`) REFERENCES `services_servicecategory` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `services_servicecategory` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `services_servicecategory_firm_id_name_unique` (`firm_id`,`name`),
  KEY `services_servicecategory_created_at_index` (`created_at`),
  CONSTRAINT `services_servicecategory_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `services_tasktype` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `service_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `code` varchar(50) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `default_due_rule` json NOT NULL,
  `recurrence` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'none',
  `default_priority` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'normal',
  `requires_fy` tinyint(1) NOT NULL DEFAULT '1',
  `requires_period` tinyint(1) NOT NULL DEFAULT '1',
  `period_kind` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'month',
  `is_billable_default` tinyint(1) NOT NULL DEFAULT '1',
  `uses_assessment_year` tinyint(1) NOT NULL DEFAULT '0',
  `allow_out_of_order_milestones` tinyint(1) NOT NULL DEFAULT '0',
  `is_active` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `services_tasktype_service_id_name_unique` (`service_id`,`name`),
  KEY `services_tasktype_created_at_index` (`created_at`),
  CONSTRAINT `services_tasktype_service_id_foreign` FOREIGN KEY (`service_id`) REFERENCES `services_service` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `services_tasktypetodotemplate` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `task_type_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `text` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_mandatory` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `services_tasktypetodotemplate_task_type_id_foreign` (`task_type_id`),
  KEY `services_tasktypetodotemplate_created_at_index` (`created_at`),
  CONSTRAINT `services_tasktypetodotemplate_task_type_id_foreign` FOREIGN KEY (`task_type_id`) REFERENCES `services_tasktype` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_personaltodo` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `text` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `is_done` tinyint(1) NOT NULL DEFAULT '0',
  `due_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tasks_personaltodo_user_id_foreign` (`user_id`),
  KEY `tasks_personaltodo_created_at_index` (`created_at`),
  CONSTRAINT `tasks_personaltodo_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_stickynote` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `title` varchar(100) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT '',
  `content` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `color` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'yellow',
  PRIMARY KEY (`id`),
  KEY `tasks_stickynote_user_id_foreign` (`user_id`),
  KEY `tasks_stickynote_created_at_index` (`created_at`),
  CONSTRAINT `tasks_stickynote_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_task` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `branch_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `task_number` varchar(50) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `client_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `task_type_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `task_type_name_snapshot` varchar(150) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `fy_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `period_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `title` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `description` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `status` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'not_started',
  `priority` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'normal',
  `due_date` date NOT NULL,
  `due_date_source` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'rule',
  `start_date` date DEFAULT NULL,
  `completed_at` datetime(6) DEFAULT NULL,
  `completed_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `assigned_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `leader_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `manager_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `billing_state` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'unbilled',
  `on_hold_reason` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `deleted_at` datetime(6) DEFAULT NULL,
  `deleted_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `delete_reason` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `source` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'manual',
  `bulk_batch_run_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `custom_fields` json NOT NULL,
  `version` int unsigned NOT NULL DEFAULT '1',
  `active_period_id` char(36) COLLATE utf8mb4_0900_as_cs GENERATED ALWAYS AS ((case when (`status` <> _utf8mb4'deleted') then `period_id` else NULL end)) VIRTUAL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tasks_task_task_number_unique` (`task_number`),
  UNIQUE KEY `unique_client_task_period` (`client_id`,`task_type_id`,`fy_id`,`active_period_id`),
  KEY `tasks_task_branch_id_foreign` (`branch_id`),
  KEY `tasks_task_task_type_id_foreign` (`task_type_id`),
  KEY `tasks_task_fy_id_foreign` (`fy_id`),
  KEY `tasks_task_period_id_foreign` (`period_id`),
  KEY `tasks_task_completed_by_id_foreign` (`completed_by_id`),
  KEY `tasks_task_assigned_user_id_foreign` (`assigned_user_id`),
  KEY `tasks_task_leader_user_id_foreign` (`leader_user_id`),
  KEY `tasks_task_manager_user_id_foreign` (`manager_user_id`),
  KEY `tasks_task_created_by_id_foreign` (`created_by_id`),
  KEY `tasks_task_deleted_by_id_foreign` (`deleted_by_id`),
  KEY `tasks_task_firm_id_status_due_date_index` (`firm_id`,`status`,`due_date`),
  KEY `tasks_task_firm_id_assigned_user_id_status_index` (`firm_id`,`assigned_user_id`,`status`),
  KEY `tasks_task_firm_id_client_id_status_index` (`firm_id`,`client_id`,`status`),
  KEY `tasks_task_created_at_index` (`created_at`),
  KEY `tasks_task_title_index` (`title`),
  KEY `tasks_task_status_index` (`status`),
  KEY `tasks_task_priority_index` (`priority`),
  KEY `tasks_task_due_date_index` (`due_date`),
  CONSTRAINT `tasks_task_assigned_user_id_foreign` FOREIGN KEY (`assigned_user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_task_branch_id_foreign` FOREIGN KEY (`branch_id`) REFERENCES `accounts_branch` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tasks_task_client_id_foreign` FOREIGN KEY (`client_id`) REFERENCES `clients_client` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tasks_task_completed_by_id_foreign` FOREIGN KEY (`completed_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_task_created_by_id_foreign` FOREIGN KEY (`created_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_task_deleted_by_id_foreign` FOREIGN KEY (`deleted_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_task_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tasks_task_fy_id_foreign` FOREIGN KEY (`fy_id`) REFERENCES `periods_financialyear` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tasks_task_leader_user_id_foreign` FOREIGN KEY (`leader_user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_task_manager_user_id_foreign` FOREIGN KEY (`manager_user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_task_period_id_foreign` FOREIGN KEY (`period_id`) REFERENCES `periods_period` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tasks_task_task_type_id_foreign` FOREIGN KEY (`task_type_id`) REFERENCES `services_tasktype` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_taskassignmentlog` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `field` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `old_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `new_user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `changed_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `changed_at` datetime(6) NOT NULL,
  `reason` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `trigger` varchar(15) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'manual',
  PRIMARY KEY (`id`),
  KEY `tasks_taskassignmentlog_task_id_foreign` (`task_id`),
  KEY `tasks_taskassignmentlog_old_user_id_foreign` (`old_user_id`),
  KEY `tasks_taskassignmentlog_new_user_id_foreign` (`new_user_id`),
  KEY `tasks_taskassignmentlog_changed_by_id_foreign` (`changed_by_id`),
  KEY `tasks_taskassignmentlog_created_at_index` (`created_at`),
  CONSTRAINT `tasks_taskassignmentlog_changed_by_id_foreign` FOREIGN KEY (`changed_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_taskassignmentlog_new_user_id_foreign` FOREIGN KEY (`new_user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_taskassignmentlog_old_user_id_foreign` FOREIGN KEY (`old_user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_taskassignmentlog_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_taskattachment` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `uploaded_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `file_name` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `file` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `mime` varchar(100) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `size_bytes` bigint NOT NULL,
  `storage_key` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `sha256` varchar(64) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `is_client_visible` tinyint(1) NOT NULL DEFAULT '0',
  `deleted_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `tasks_taskattachment_task_id_foreign` (`task_id`),
  KEY `tasks_taskattachment_uploaded_by_id_foreign` (`uploaded_by_id`),
  KEY `tasks_taskattachment_created_at_index` (`created_at`),
  CONSTRAINT `tasks_taskattachment_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tasks_taskattachment_uploaded_by_id_foreign` FOREIGN KEY (`uploaded_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_taskcomment` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `body` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `mentions` json NOT NULL,
  `edited_at` datetime(6) DEFAULT NULL,
  `is_internal` tinyint(1) NOT NULL DEFAULT '1',
  PRIMARY KEY (`id`),
  KEY `tasks_taskcomment_task_id_foreign` (`task_id`),
  KEY `tasks_taskcomment_user_id_foreign` (`user_id`),
  KEY `tasks_taskcomment_created_at_index` (`created_at`),
  CONSTRAINT `tasks_taskcomment_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tasks_taskcomment_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_taskissue` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `label_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `detail` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  `raised_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `raised_at` datetime(6) NOT NULL,
  `due_date` date DEFAULT NULL,
  `status` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'open',
  `resolved_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `resolved_at` datetime(6) DEFAULT NULL,
  `resolution_note` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  PRIMARY KEY (`id`),
  KEY `tasks_taskissue_task_id_foreign` (`task_id`),
  KEY `tasks_taskissue_label_id_foreign` (`label_id`),
  KEY `tasks_taskissue_raised_by_id_foreign` (`raised_by_id`),
  KEY `tasks_taskissue_resolved_by_id_foreign` (`resolved_by_id`),
  KEY `tasks_taskissue_created_at_index` (`created_at`),
  KEY `tasks_taskissue_status_index` (`status`),
  CONSTRAINT `tasks_taskissue_label_id_foreign` FOREIGN KEY (`label_id`) REFERENCES `services_pendingissuelabel` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tasks_taskissue_raised_by_id_foreign` FOREIGN KEY (`raised_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_taskissue_resolved_by_id_foreign` FOREIGN KEY (`resolved_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_taskissue_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_taskmember` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `added_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `removed_at` datetime(6) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tasks_taskmember_task_id_user_id_unique` (`task_id`,`user_id`),
  KEY `tasks_taskmember_user_id_foreign` (`user_id`),
  KEY `tasks_taskmember_added_by_id_foreign` (`added_by_id`),
  KEY `tasks_taskmember_created_at_index` (`created_at`),
  CONSTRAINT `tasks_taskmember_added_by_id_foreign` FOREIGN KEY (`added_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_taskmember_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tasks_taskmember_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_taskmilestoneprogress` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `milestone_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `status` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'pending',
  `done_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `done_at` datetime(6) DEFAULT NULL,
  `note` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `tasks_taskmilestoneprogress_task_id_milestone_id_unique` (`task_id`,`milestone_id`),
  KEY `tasks_taskmilestoneprogress_milestone_id_foreign` (`milestone_id`),
  KEY `tasks_taskmilestoneprogress_done_by_id_foreign` (`done_by_id`),
  KEY `tasks_taskmilestoneprogress_created_at_index` (`created_at`),
  CONSTRAINT `tasks_taskmilestoneprogress_done_by_id_foreign` FOREIGN KEY (`done_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_taskmilestoneprogress_milestone_id_foreign` FOREIGN KEY (`milestone_id`) REFERENCES `services_milestone` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `tasks_taskmilestoneprogress_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_tasksequence` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `firm_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `year` int NOT NULL,
  `last_number` int unsigned NOT NULL DEFAULT '0',
  PRIMARY KEY (`id`),
  UNIQUE KEY `tasks_tasksequence_firm_id_year_unique` (`firm_id`,`year`),
  CONSTRAINT `tasks_tasksequence_firm_id_foreign` FOREIGN KEY (`firm_id`) REFERENCES `accounts_firm` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_taskstatuslog` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `old_status` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `new_status` varchar(20) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `changed_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `changed_at` datetime(6) NOT NULL,
  `reason` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  PRIMARY KEY (`id`),
  KEY `tasks_taskstatuslog_task_id_foreign` (`task_id`),
  KEY `tasks_taskstatuslog_changed_by_id_foreign` (`changed_by_id`),
  KEY `tasks_taskstatuslog_created_at_index` (`created_at`),
  CONSTRAINT `tasks_taskstatuslog_changed_by_id_foreign` FOREIGN KEY (`changed_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_taskstatuslog_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_tasktimelog` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `user_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `work_date` date NOT NULL,
  `minutes` int unsigned NOT NULL,
  `is_billable` tinyint(1) NOT NULL DEFAULT '1',
  `note` text COLLATE utf8mb4_0900_as_cs NOT NULL,
  PRIMARY KEY (`id`),
  KEY `tasks_tasktimelog_task_id_foreign` (`task_id`),
  KEY `tasks_tasktimelog_user_id_foreign` (`user_id`),
  KEY `tasks_tasktimelog_created_at_index` (`created_at`),
  KEY `tasks_tasktimelog_work_date_index` (`work_date`),
  CONSTRAINT `tasks_tasktimelog_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE,
  CONSTRAINT `tasks_tasktimelog_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `tasks_tasktodo` (
  `id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `created_at` datetime(6) NOT NULL,
  `updated_at` datetime(6) NOT NULL,
  `task_id` char(36) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `text` varchar(255) COLLATE utf8mb4_0900_as_cs NOT NULL,
  `is_done` tinyint(1) NOT NULL DEFAULT '0',
  `done_by_id` char(36) COLLATE utf8mb4_0900_as_cs DEFAULT NULL,
  `done_at` datetime(6) DEFAULT NULL,
  `sort_order` int unsigned NOT NULL DEFAULT '0',
  `is_mandatory` tinyint(1) NOT NULL DEFAULT '0',
  `source` varchar(10) COLLATE utf8mb4_0900_as_cs NOT NULL DEFAULT 'template',
  PRIMARY KEY (`id`),
  KEY `tasks_tasktodo_task_id_foreign` (`task_id`),
  KEY `tasks_tasktodo_done_by_id_foreign` (`done_by_id`),
  KEY `tasks_tasktodo_created_at_index` (`created_at`),
  CONSTRAINT `tasks_tasktodo_done_by_id_foreign` FOREIGN KEY (`done_by_id`) REFERENCES `accounts_user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `tasks_tasktodo_task_id_foreign` FOREIGN KEY (`task_id`) REFERENCES `tasks_task` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

CREATE TABLE `account_sessions` (
  `token_hash` char(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
  `user_id` char(36) NOT NULL,
  `expires_at` datetime NOT NULL,
  INDEX `account_sessions_user_expiry` (`user_id`, `expires_at`),
  INDEX `account_sessions_expiry` (`expires_at`),
  FOREIGN KEY (`user_id`) REFERENCES `accounts_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_as_cs;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TRIGGER auditlog_no_update BEFORE UPDATE ON common_auditlog FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'common_auditlog is append-only: UPDATE refused';

CREATE TRIGGER auditlog_no_delete BEFORE DELETE ON common_auditlog FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'common_auditlog is append-only: DELETE refused';
