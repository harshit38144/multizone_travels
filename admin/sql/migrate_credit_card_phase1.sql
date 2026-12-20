-- Credit Card Management — Phase 1 schema
-- Non-destructive production migration. Safe to run more than once.
-- Preserves existing credit_card_banks and credit_cards rows.
-- Does not store full card numbers, CVV, PIN, or OTP.

DELIMITER $$

DROP PROCEDURE IF EXISTS cc_add_column_if_missing $$
CREATE PROCEDURE cc_add_column_if_missing(
  IN p_table VARCHAR(64),
  IN p_column VARCHAR(64),
  IN p_definition TEXT
)
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table
      AND COLUMN_NAME = p_column
  ) THEN
    SET @cc_sql = CONCAT('ALTER TABLE `', p_table, '` ADD COLUMN `', p_column, '` ', p_definition);
    PREPARE cc_stmt FROM @cc_sql;
    EXECUTE cc_stmt;
    DEALLOCATE PREPARE cc_stmt;
  END IF;
END $$

DROP PROCEDURE IF EXISTS cc_drop_index_if_exists $$
CREATE PROCEDURE cc_drop_index_if_exists(
  IN p_table VARCHAR(64),
  IN p_index VARCHAR(64)
)
BEGIN
  IF EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table
      AND INDEX_NAME = p_index
  ) THEN
    SET @cc_sql = CONCAT('ALTER TABLE `', p_table, '` DROP INDEX `', p_index, '`');
    PREPARE cc_stmt FROM @cc_sql;
    EXECUTE cc_stmt;
    DEALLOCATE PREPARE cc_stmt;
  END IF;
END $$

DROP PROCEDURE IF EXISTS cc_add_index_if_missing $$
CREATE PROCEDURE cc_add_index_if_missing(
  IN p_table VARCHAR(64),
  IN p_index VARCHAR(64),
  IN p_definition TEXT
)
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table
      AND INDEX_NAME = p_index
  ) THEN
    SET @cc_sql = CONCAT('ALTER TABLE `', p_table, '` ADD ', p_definition);
    PREPARE cc_stmt FROM @cc_sql;
    EXECUTE cc_stmt;
    DEALLOCATE PREPARE cc_stmt;
  END IF;
END $$

DROP PROCEDURE IF EXISTS cc_add_fk_if_missing $$
CREATE PROCEDURE cc_add_fk_if_missing(
  IN p_table VARCHAR(64),
  IN p_constraint VARCHAR(64),
  IN p_definition TEXT
)
BEGIN
  IF NOT EXISTS (
    SELECT 1
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = p_table
      AND CONSTRAINT_NAME = p_constraint
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
  ) THEN
    SET @cc_sql = CONCAT('ALTER TABLE `', p_table, '` ADD CONSTRAINT `', p_constraint, '` ', p_definition);
    PREPARE cc_stmt FROM @cc_sql;
    EXECUTE cc_stmt;
    DEALLOCATE PREPARE cc_stmt;
  END IF;
END $$

DELIMITER ;

CREATE TABLE IF NOT EXISTS `credit_card_banks` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `name` VARCHAR(120) NOT NULL,
  `name_key` VARCHAR(120) NOT NULL,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cc_bank_org_name` (`org_id`, `name_key`),
  KEY `idx_cc_bank_org` (`org_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_cards` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `bank_id` INT UNSIGNED NOT NULL,
  `parent_card_id` INT UNSIGNED DEFAULT NULL,
  `card_name` VARCHAR(120) NOT NULL,
  `holder_name` VARCHAR(120) DEFAULT NULL,
  `last4` CHAR(4) NOT NULL,
  `card_type` ENUM('credit','addon') NOT NULL DEFAULT 'credit',
  `credit_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `available_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `statement_day` TINYINT UNSIGNED DEFAULT NULL,
  `due_day` TINYINT UNSIGNED DEFAULT NULL,
  `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
  `remarks` VARCHAR(500) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_credit_cards_bank` (`bank_id`),
  KEY `idx_credit_cards_status` (`status`),
  KEY `idx_credit_cards_name` (`card_name`),
  KEY `idx_cc_cards_org` (`org_id`),
  KEY `idx_cc_cards_parent` (`parent_card_id`),
  CONSTRAINT `fk_credit_cards_bank` FOREIGN KEY (`bank_id`) REFERENCES `credit_card_banks` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CALL cc_add_column_if_missing('credit_card_banks', 'org_id', 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`');
CALL cc_add_column_if_missing('credit_card_banks', 'updated_by', 'INT DEFAULT NULL AFTER `created_by`');
CALL cc_drop_index_if_exists('credit_card_banks', 'uniq_credit_card_bank_name');
CALL cc_add_index_if_missing('credit_card_banks', 'uniq_cc_bank_org_name', 'UNIQUE KEY `uniq_cc_bank_org_name` (`org_id`, `name_key`)');
CALL cc_add_index_if_missing('credit_card_banks', 'idx_cc_bank_org', 'KEY `idx_cc_bank_org` (`org_id`)');

CALL cc_add_column_if_missing('credit_cards', 'org_id', 'INT UNSIGNED NOT NULL DEFAULT 1 AFTER `id`');
CALL cc_add_column_if_missing('credit_cards', 'parent_card_id', 'INT UNSIGNED DEFAULT NULL AFTER `bank_id`');
CALL cc_add_column_if_missing('credit_cards', 'updated_by', 'INT DEFAULT NULL AFTER `created_by`');
ALTER TABLE `credit_cards`
  MODIFY `last4` CHAR(4) NOT NULL,
  MODIFY `credit_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  MODIFY `available_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00;
CALL cc_add_index_if_missing('credit_cards', 'idx_cc_cards_org', 'KEY `idx_cc_cards_org` (`org_id`)');
CALL cc_add_index_if_missing('credit_cards', 'idx_cc_cards_parent', 'KEY `idx_cc_cards_parent` (`parent_card_id`)');
CALL cc_add_fk_if_missing('credit_cards', 'fk_cc_cards_parent', 'FOREIGN KEY (`parent_card_id`) REFERENCES `credit_cards` (`id`) ON DELETE SET NULL');

CREATE TABLE IF NOT EXISTS `credit_card_bills` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `card_id` INT UNSIGNED NOT NULL,
  `cycle_year` SMALLINT UNSIGNED NOT NULL,
  `cycle_month` TINYINT UNSIGNED NOT NULL,
  `bill_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `statement_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `minimum_due` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `paid_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `pending_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `status` ENUM('unpaid','partial','paid','overdue') NOT NULL DEFAULT 'unpaid',
  `notes` VARCHAR(500) DEFAULT NULL,
  `reward_points` INT NOT NULL DEFAULT 0,
  `statement_file` VARCHAR(255) DEFAULT NULL,
  `statement_original_name` VARCHAR(180) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cc_bill_cycle` (`org_id`, `card_id`, `cycle_year`, `cycle_month`),
  KEY `idx_cc_bills_card` (`card_id`),
  KEY `idx_cc_bills_due` (`org_id`, `due_date`),
  KEY `idx_cc_bills_status` (`org_id`, `status`),
  CONSTRAINT `fk_cc_bills_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_card_payments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `card_id` INT UNSIGNED NOT NULL,
  `payment_date` DATE NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `payment_method` VARCHAR(40) NOT NULL DEFAULT 'bank_transfer',
  `paid_from_account` VARCHAR(120) DEFAULT NULL,
  `reference_no` VARCHAR(80) DEFAULT NULL,
  `notes` VARCHAR(500) DEFAULT NULL,
  `receipt_file` VARCHAR(255) DEFAULT NULL,
  `receipt_original_name` VARCHAR(180) DEFAULT NULL,
  `idempotency_key` VARCHAR(64) DEFAULT NULL,
  `status` ENUM('posted','void') NOT NULL DEFAULT 'posted',
  `reversed_at` DATETIME DEFAULT NULL,
  `reversed_by` INT DEFAULT NULL,
  `reversal_reason` VARCHAR(500) DEFAULT NULL,
  `corrected_at` DATETIME DEFAULT NULL,
  `corrected_by` INT DEFAULT NULL,
  `correction_reason` VARCHAR(500) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cc_payments_card` (`card_id`),
  KEY `idx_cc_payments_org_date` (`org_id`, `payment_date`),
  UNIQUE KEY `uniq_cc_payment_idempotency` (`org_id`, `idempotency_key`),
  CONSTRAINT `fk_cc_payments_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_card_payment_allocations` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `payment_id` INT UNSIGNED NOT NULL,
  `bill_id` INT UNSIGNED NOT NULL,
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cc_payment_bill` (`payment_id`, `bill_id`),
  KEY `idx_cc_alloc_bill` (`bill_id`),
  KEY `idx_cc_alloc_org` (`org_id`),
  CONSTRAINT `fk_cc_alloc_payment` FOREIGN KEY (`payment_id`) REFERENCES `credit_card_payments` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cc_alloc_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_card_adjustments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `card_id` INT UNSIGNED NOT NULL,
  `bill_id` INT UNSIGNED DEFAULT NULL,
  `adjustment_type` ENUM('fee','interest','refund','credit','waiver','other') NOT NULL DEFAULT 'other',
  `effect` ENUM('increase','decrease') NOT NULL DEFAULT 'increase',
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `adjustment_date` DATE NOT NULL,
  `notes` VARCHAR(500) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cc_adj_card` (`card_id`),
  KEY `idx_cc_adj_bill` (`bill_id`),
  KEY `idx_cc_adj_org` (`org_id`),
  CONSTRAINT `fk_cc_adj_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`),
  CONSTRAINT `fk_cc_adj_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_card_rewards` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `card_id` INT UNSIGNED NOT NULL,
  `bill_id` INT UNSIGNED DEFAULT NULL,
  `entry_type` ENUM('earn','redeem','expire','adjust') NOT NULL DEFAULT 'earn',
  `points` INT NOT NULL DEFAULT 0,
  `cash_value` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `entry_date` DATE NOT NULL,
  `notes` VARCHAR(500) DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cc_rewards_card` (`card_id`),
  KEY `idx_cc_rewards_bill` (`bill_id`),
  KEY `idx_cc_rewards_org` (`org_id`),
  CONSTRAINT `fk_cc_rewards_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`),
  CONSTRAINT `fk_cc_rewards_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_card_reminders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `card_id` INT UNSIGNED NOT NULL,
  `bill_id` INT UNSIGNED DEFAULT NULL,
  `reminder_type` ENUM('due','overdue','statement','custom') NOT NULL DEFAULT 'due',
  `remind_on` DATE NOT NULL,
  `channel` ENUM('in_app','email') NOT NULL DEFAULT 'in_app',
  `status` ENUM('pending','sent','dismissed','cancelled') NOT NULL DEFAULT 'pending',
  `message` VARCHAR(500) DEFAULT NULL,
  `sent_at` DATETIME DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cc_reminders_due` (`org_id`, `remind_on`, `status`),
  KEY `idx_cc_reminders_card` (`card_id`),
  KEY `idx_cc_reminders_bill` (`bill_id`),
  CONSTRAINT `fk_cc_reminders_card` FOREIGN KEY (`card_id`) REFERENCES `credit_cards` (`id`),
  CONSTRAINT `fk_cc_reminders_bill` FOREIGN KEY (`bill_id`) REFERENCES `credit_card_bills` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_card_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cc_settings_org_key` (`org_id`, `setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `credit_card_audit_logs` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `entity_type` VARCHAR(40) NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL DEFAULT 0,
  `action` VARCHAR(40) NOT NULL,
  `before_json` LONGTEXT,
  `after_json` LONGTEXT,
  `created_by` INT DEFAULT NULL,
  `updated_by` INT DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cc_audit_entity` (`org_id`, `entity_type`, `entity_id`),
  KEY `idx_cc_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `credit_card_banks` (`org_id`, `name`, `name_key`)
SELECT 1, seed.name, seed.name_key
FROM (
  SELECT 'HDFC Bank' AS name, 'hdfc bank' AS name_key
  UNION ALL SELECT 'SBI Bank', 'sbi bank'
  UNION ALL SELECT 'ICICI Bank', 'icici bank'
  UNION ALL SELECT 'Axis Bank', 'axis bank'
  UNION ALL SELECT 'IndusInd Bank', 'indusind bank'
  UNION ALL SELECT 'American Express', 'american express'
  UNION ALL SELECT 'Yes Bank', 'yes bank'
  UNION ALL SELECT 'Kotak Mahindra', 'kotak mahindra'
  UNION ALL SELECT 'IDFC First', 'idfc first'
  UNION ALL SELECT 'Standard Chartered', 'standard chartered'
) AS seed
WHERE NOT EXISTS (
  SELECT 1 FROM `credit_card_banks` existing
  WHERE existing.org_id = 1 AND existing.name_key = seed.name_key
);

INSERT INTO `credit_card_settings` (`org_id`, `setting_key`, `setting_value`)
SELECT 1, seed.setting_key, seed.setting_value
FROM (
  SELECT 'currency' AS setting_key, 'INR' AS setting_value
  UNION ALL SELECT 'reminder_days_before', '3'
  UNION ALL SELECT 'organization_name', 'Multizone Travels'
) AS seed
WHERE NOT EXISTS (
  SELECT 1 FROM `credit_card_settings` existing
  WHERE existing.org_id = 1 AND existing.setting_key = seed.setting_key
);

DROP PROCEDURE IF EXISTS cc_add_column_if_missing;
DROP PROCEDURE IF EXISTS cc_drop_index_if_exists;
DROP PROCEDURE IF EXISTS cc_add_index_if_missing;
DROP PROCEDURE IF EXISTS cc_add_fk_if_missing;
