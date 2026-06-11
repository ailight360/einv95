-- ============================================================
-- Supplier Ledger Module — Database Schema
-- Safe to re-run (IF NOT EXISTS throughout)
-- Run once after Phase 1 deployment
-- ============================================================

-- ── supplier_invoices ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `supplier_invoices` (
  `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `supplier_id`  INT UNSIGNED   NOT NULL,
  `invoice_no`   VARCHAR(60)    NOT NULL,
  `invoice_date` DATE           NOT NULL,
  `due_date`     DATE           DEFAULT NULL,
  `ref_no`       VARCHAR(80)    DEFAULT '',
  `subtotal`     DECIMAL(14,2)  DEFAULT 0,
  `discount`     DECIMAL(14,2)  DEFAULT 0,
  `tax_pct`      DECIMAL(6,2)   DEFAULT 0,
  `tax_amount`   DECIMAL(14,2)  DEFAULT 0,
  `total`        DECIMAL(14,2)  DEFAULT 0,
  `amount_paid`  DECIMAL(14,2)  DEFAULT 0,
  `balance_due`  DECIMAL(14,2)  DEFAULT 0,
  `status`       ENUM('draft','received','partial','paid','void') DEFAULT 'draft',
  `note`         TEXT           DEFAULT NULL,
  `created_by`   INT UNSIGNED   DEFAULT NULL,
  `created_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_supp_inv_no` (`invoice_no`),
  KEY `idx_si_supplier`   (`supplier_id`),
  KEY `idx_si_date`       (`invoice_date`),
  KEY `idx_si_status`     (`status`),
  FOREIGN KEY (`supplier_id`) REFERENCES `companies`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── supplier_invoice_items ───────────────────────────────────
CREATE TABLE IF NOT EXISTS `supplier_invoice_items` (
  `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_id`   INT UNSIGNED   NOT NULL,
  `product_id`   INT UNSIGNED   DEFAULT NULL,
  `description`  VARCHAR(255)   NOT NULL DEFAULT '',
  `qty`          DECIMAL(12,3)  DEFAULT 0,
  `unit`         VARCHAR(40)    DEFAULT '',
  `unit_price`   DECIMAL(14,4)  DEFAULT 0,
  `line_total`   DECIMAL(14,2)  DEFAULT 0,
  `sort_order`   TINYINT UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `fk_sii_inv`  (`invoice_id`),
  KEY `fk_sii_prod` (`product_id`),
  FOREIGN KEY (`invoice_id`) REFERENCES `supplier_invoices`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`) REFERENCES `dropdown_values`(`id`)   ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── supplier_payments ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `supplier_payments` (
  `id`           INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  `invoice_id`   INT UNSIGNED   NOT NULL,
  `supplier_id`  INT UNSIGNED   NOT NULL,
  `payment_date` DATE           NOT NULL,
  `amount`       DECIMAL(14,2)  NOT NULL,
  `method`       ENUM('cash','bank_transfer','cheque','other') DEFAULT 'cash',
  `voucher_no`   VARCHAR(60)    DEFAULT '',
  `reference`    VARCHAR(120)   DEFAULT '',
  `note`         TEXT           DEFAULT NULL,
  `created_at`   DATETIME       DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_sp_inv`  (`invoice_id`),
  KEY `fk_sp_supp` (`supplier_id`),
  FOREIGN KEY (`invoice_id`)  REFERENCES `supplier_invoices`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`supplier_id`) REFERENCES `companies`(`id`)          ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Extend dropdown_values ENUM for supplier products ───────
-- Safe to run on live installs — MODIFY COLUMN only adds a value to the ENUM.
-- Existing rows are unaffected; MySQL ENUM extension never invalidates stored data.
ALTER TABLE `dropdown_values`
  MODIFY `type` ENUM('product','mfg','qty_uom','sources','material','supplier_product') NOT NULL;

-- ── Enable module in app_settings ───────────────────────────
INSERT IGNORE INTO app_settings (key_name, key_value)
VALUES ('module_supplier_ledger', '1');
