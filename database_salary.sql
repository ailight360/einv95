-- ============================================================
-- Salary Module — database_salary.sql
-- Safe to re-run: all statements use IF NOT EXISTS / INSERT IGNORE
-- Run AFTER database_master.sql on the same database.
-- ============================================================

-- ── employees ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `employees` (
  `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `emp_code`     VARCHAR(30)   DEFAULT NULL,
  `full_name`    VARCHAR(150)  NOT NULL,
  `designation`  VARCHAR(100)  DEFAULT NULL,
  `mobile`       VARCHAR(30)   DEFAULT NULL,
  `address`      TEXT          DEFAULT NULL,
  `join_date`    DATE          DEFAULT NULL,
  `is_active`    TINYINT(1)    NOT NULL DEFAULT 1,
  `created_by`   INT UNSIGNED  DEFAULT NULL,
  `created_at`   TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_emp_code` (`emp_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── salary_packages ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `salary_packages` (
  `id`             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `employee_id`    INT UNSIGNED  NOT NULL,
  `effective_from` DATE          NOT NULL,
  `basic`          DECIMAL(12,2) NOT NULL DEFAULT 0,
  `house_rent`     DECIMAL(12,2) NOT NULL DEFAULT 0,
  `breakfast`      DECIMAL(12,2) NOT NULL DEFAULT 0,
  `mobile`         DECIMAL(12,2) NOT NULL DEFAULT 0,
  `total_monthly`  DECIMAL(12,2) GENERATED ALWAYS AS
                     (`basic`+`house_rent`+`breakfast`+`mobile`) STORED,
  `created_by`     INT UNSIGNED  DEFAULT NULL,
  `created_at`     TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_sp_eff` (`employee_id`, `effective_from`),
  KEY `fk_sp_emp` (`employee_id`),
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── salary_months ─────────────────────────────────────────────
-- One row per employee per month. Locked on status = 'saved'.
CREATE TABLE IF NOT EXISTS `salary_months` (
  `id`               INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `employee_id`      INT UNSIGNED  NOT NULL,
  `sal_year`         SMALLINT      NOT NULL,
  `sal_month`        TINYINT       NOT NULL,
  `package_id`       INT UNSIGNED  NOT NULL,
  `month_days`       TINYINT       NOT NULL,
  `friday_count`     TINYINT       NOT NULL,
  `days_worked`      TINYINT       NOT NULL DEFAULT 0,
  `leave_days`       TINYINT       NOT NULL DEFAULT 0,
  `absent_days`      TINYINT       NOT NULL DEFAULT 0,
  `ot_hours`         DECIMAL(6,2)  NOT NULL DEFAULT 0,
  `daily_rate`       DECIMAL(12,4) NOT NULL,
  `paid_days`        TINYINT       NOT NULL,
  `salary_earned`    DECIMAL(12,2) NOT NULL,
  `ot_pay`           DECIMAL(12,2) NOT NULL DEFAULT 0,
  `bonus`            DECIMAL(12,2) NOT NULL DEFAULT 0,
  `gross_pay`        DECIMAL(12,2) NOT NULL,
  `advance_deducted` DECIMAL(12,2) NOT NULL DEFAULT 0,
  `due_brought_fwd`  DECIMAL(12,2) NOT NULL DEFAULT 0,
  `net_pay`          DECIMAL(12,2) NOT NULL,
  `due_carried_fwd`  DECIMAL(12,2) NOT NULL DEFAULT 0,
  `status`           ENUM('draft','saved','approved') NOT NULL DEFAULT 'draft',
  `processed_by`     INT UNSIGNED  DEFAULT NULL,
  `processed_at`     TIMESTAMP     DEFAULT NULL,
  `created_at`       TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_emp_month` (`employee_id`,`sal_year`,`sal_month`),
  KEY `fk_sm_emp` (`employee_id`),
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`package_id`)  REFERENCES `salary_packages`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── salary_advances ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS `salary_advances` (
  `id`            INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  `employee_id`   INT UNSIGNED  NOT NULL,
  `given_date`    DATE          NOT NULL,
  `amount`        DECIMAL(12,2) NOT NULL,
  `deduct_year`   SMALLINT      NOT NULL,
  `deduct_month`  TINYINT       NOT NULL,
  `note`          VARCHAR(255)  DEFAULT NULL,
  `status`        ENUM('pending','deducted') NOT NULL DEFAULT 'pending',
  `created_by`    INT UNSIGNED  DEFAULT NULL,
  `created_at`    TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_sadv_emp` (`employee_id`),
  FOREIGN KEY (`employee_id`) REFERENCES `employees`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── app_settings: salary defaults ─────────────────────────────
INSERT IGNORE INTO `app_settings` (`key_name`, `key_value`) VALUES
  ('salary_shift_hours', '12'),
  ('salary_off_day',     '5');

-- ══════════════════════════════════════════════════════════════
-- MIGRATION: Rename status ENUM values (processed→saved, paid→approved)
-- and add bonus column. Safe to run on existing installs.
-- ══════════════════════════════════════════════════════════════

DROP PROCEDURE IF EXISTS _salary_migrate;
DELIMITER $$
CREATE PROCEDURE _salary_migrate()
BEGIN

  -- 1. Rename ENUM values in existing data
  IF EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'salary_months'
  ) THEN
    UPDATE `salary_months` SET `status` = 'saved'    WHERE `status` = 'processed';
    UPDATE `salary_months` SET `status` = 'approved' WHERE `status` = 'paid';

    ALTER TABLE `salary_months`
      MODIFY COLUMN `status`
        ENUM('draft','saved','approved') NOT NULL DEFAULT 'draft';
  END IF;

  -- 2. Add bonus column if missing
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'salary_months'
      AND COLUMN_NAME  = 'bonus'
  ) THEN
    ALTER TABLE `salary_months`
      ADD COLUMN `bonus` DECIMAL(12,2) NOT NULL DEFAULT 0
      AFTER `ot_pay`;
  END IF;

  -- 3. Add unique constraints if missing (upgrade from pre-phase6)
  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'employees'
      AND INDEX_NAME   = 'uniq_emp_code'
  ) THEN
    ALTER TABLE `employees` ADD UNIQUE KEY `uniq_emp_code` (`emp_code`);
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'salary_packages'
      AND INDEX_NAME   = 'uniq_sp_eff'
  ) THEN
    ALTER TABLE `salary_packages` ADD UNIQUE KEY `uniq_sp_eff` (`employee_id`, `effective_from`);
  END IF;

END$$
DELIMITER ;
CALL _salary_migrate();
DROP PROCEDURE IF EXISTS _salary_migrate;
