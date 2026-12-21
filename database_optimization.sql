-- =============================================================================
-- AIT ERP Database Optimization Script
-- Safe optimizations: Adding missing foreign-key indexes, harmonizing collations,
-- and defragmenting InnoDB tables without any data loss or column removal.
-- =============================================================================

USE aiterpoct5;

-- 1. Standardize Collation across tables to avoid join collation mismatch
ALTER TABLE `ord_item_attributes` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `sys_employee_departments` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `prod_order_completed_stages` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `sys_access_presets` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 2. Add High-Performance Missing Indexes
-- ord_item_attributes: Speed up item attribute queries (previously unindexed fk_item_id)
ALTER TABLE `ord_item_attributes` 
  ADD INDEX `idx_ord_item_attr_fk_item` (`fk_item_id`);

-- cat_items_catalog: Speed up catalog category & material joins
ALTER TABLE `cat_items_catalog` 
  ADD INDEX `idx_cat_items_category` (`fk_category_id`),
  ADD INDEX `idx_cat_items_material` (`fk_material_id`);

-- prod_order_state: Compound index for stage & updated_at sorting in Taskboard
ALTER TABLE `prod_order_state` 
  ADD INDEX `idx_state_stage_updated` (`fk_current_stage_id`, `updated_at`);

-- prod_stage_attachments: Speed up stage attachment lookups by item & history
ALTER TABLE `prod_stage_attachments` 
  ADD INDEX `idx_stage_attach_item` (`fk_item_id`),
  ADD INDEX `idx_stage_attach_history` (`fk_history_id`);

-- ord_orders: Speed up external order lookups during imports & active status filter
ALTER TABLE `ord_orders` 
  ADD INDEX `idx_ord_orders_external` (`external_order_id`),
  ADD INDEX `idx_ord_orders_active_date` (`is_deleted`, `is_active`, `order_date`);

-- prod_assignments: Compound index for employee assignments by status
ALTER TABLE `prod_assignments` 
  ADD INDEX `idx_prod_assign_emp_status` (`fk_employee_id`, `fk_status_id`);

-- sys_notifications: Notification polling & unread badge counters
ALTER TABLE `sys_notifications` 
  ADD INDEX `idx_sys_notif_emp_read` (`fk_employee_id`, `is_read`, `created_at`);

-- sys_auth_logs: Login security queries by employee & date
ALTER TABLE `sys_auth_logs` 
  ADD INDEX `idx_auth_logs_emp_date` (`fk_employee_id`, `created_at`);

-- prod_history: Timeline and activity feed queries by order & date
ALTER TABLE `prod_history` 
  ADD INDEX `idx_prod_history_order_date` (`fk_order_id`, `created_at`);

-- 3. Run ANALYZE TABLE to update query optimizer statistics
ANALYZE TABLE `ord_orders`, `ord_items`, `ord_item_attributes`, `prod_order_state`, 
              `prod_stages`, `prod_assignments`, `prod_history`, `sys_employees`, 
              `sys_roles`, `sys_notifications`, `cat_items_catalog`;
