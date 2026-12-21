-- =============================================================================
-- AIT ERP Fresh Seed: Reset Orders & Production Transactions
-- All Reference, Config, Catalog, and System Tables Remain 100% Intact
-- =============================================================================

USE aiterpoct5;

SET FOREIGN_KEY_CHECKS = 0;

-- 1. Order Details & Attribute Tables
TRUNCATE TABLE `ord_item_attributes`;
TRUNCATE TABLE `ord_items`;
TRUNCATE TABLE `ord_billing_details`;
TRUNCATE TABLE `ord_images`;
TRUNCATE TABLE `ord_invoices`;
TRUNCATE TABLE `ord_costing_additional`;
TRUNCATE TABLE `ord_costing_finalized`;
TRUNCATE TABLE `ord_costing_itemized`;
TRUNCATE TABLE `ord_deletion_audit_log`;
TRUNCATE TABLE `ord_fabrication`;
TRUNCATE TABLE `ord_fabrication_cost`;
TRUNCATE TABLE `ord_financial_history`;
TRUNCATE TABLE `ord_integration_log`;
TRUNCATE TABLE `ord_materials_usage`;
TRUNCATE TABLE `ord_order_costs`;
TRUNCATE TABLE `ord_shipment_tracking_a`;

-- 2. Production Stage & Tracking Tables
TRUNCATE TABLE `prod_assignments`;
TRUNCATE TABLE `prod_attachments`;
TRUNCATE TABLE `prod_history`;
TRUNCATE TABLE `prod_material_reconciliation`;
TRUNCATE TABLE `prod_notes`;
TRUNCATE TABLE `prod_order_completed_stages`;
TRUNCATE TABLE `prod_order_state`;
TRUNCATE TABLE `prod_stage_attachments`;

-- 3. Inventory Transactions (related to orders/POs)
TRUNCATE TABLE `inv_stock_transactions`;
TRUNCATE TABLE `inv_issue_requests`;
TRUNCATE TABLE `inv_issue_request_items`;
TRUNCATE TABLE `inv_purchase_orders`;
TRUNCATE TABLE `inv_po_items`;

-- 4. Master Orders Table
TRUNCATE TABLE `ord_orders`;

SET FOREIGN_KEY_CHECKS = 1;
