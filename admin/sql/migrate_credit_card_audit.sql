-- Credit Card Management — production audit migration
-- Non-destructive. Safe to run more than once.
-- Does not delete or rewrite existing financial records.
-- Opening any credit card admin page also applies the same schema through PHP.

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

DELIMITER ;

CALL cc_add_column_if_missing('credit_card_bills', 'reward_points', 'INT NOT NULL DEFAULT 0 AFTER `notes`');
CALL cc_add_column_if_missing('credit_card_bills', 'statement_file', 'VARCHAR(255) DEFAULT NULL AFTER `reward_points`');
CALL cc_add_column_if_missing('credit_card_bills', 'statement_original_name', 'VARCHAR(180) DEFAULT NULL AFTER `statement_file`');

CALL cc_add_column_if_missing('credit_card_payments', 'paid_from_account', 'VARCHAR(120) DEFAULT NULL AFTER `payment_method`');
CALL cc_add_column_if_missing('credit_card_payments', 'receipt_file', 'VARCHAR(255) DEFAULT NULL AFTER `notes`');
CALL cc_add_column_if_missing('credit_card_payments', 'receipt_original_name', 'VARCHAR(180) DEFAULT NULL AFTER `receipt_file`');
CALL cc_add_column_if_missing('credit_card_payments', 'idempotency_key', 'VARCHAR(64) DEFAULT NULL AFTER `receipt_original_name`');
CALL cc_add_column_if_missing('credit_card_payments', 'reversed_at', 'DATETIME DEFAULT NULL AFTER `status`');
CALL cc_add_column_if_missing('credit_card_payments', 'reversed_by', 'INT DEFAULT NULL AFTER `reversed_at`');
CALL cc_add_column_if_missing('credit_card_payments', 'reversal_reason', 'VARCHAR(500) DEFAULT NULL AFTER `reversed_by`');
CALL cc_add_column_if_missing('credit_card_payments', 'corrected_at', 'DATETIME DEFAULT NULL AFTER `reversal_reason`');
CALL cc_add_column_if_missing('credit_card_payments', 'corrected_by', 'INT DEFAULT NULL AFTER `corrected_at`');
CALL cc_add_column_if_missing('credit_card_payments', 'correction_reason', 'VARCHAR(500) DEFAULT NULL AFTER `corrected_by`');
CALL cc_add_index_if_missing('credit_card_payments', 'uniq_cc_payment_idempotency', 'UNIQUE KEY `uniq_cc_payment_idempotency` (`org_id`, `idempotency_key`)');

CALL cc_add_column_if_missing('credit_card_rewards', 'expiry_date', 'DATE DEFAULT NULL AFTER `entry_date`');
CALL cc_add_column_if_missing('credit_card_rewards', 'reference_no', 'VARCHAR(80) DEFAULT NULL AFTER `expiry_date`');
CALL cc_add_column_if_missing('credit_card_rewards', 'source', 'VARCHAR(20) NOT NULL DEFAULT ''manual'' AFTER `reference_no`');
CALL cc_add_column_if_missing('credit_card_rewards', 'correction_reason', 'VARCHAR(500) DEFAULT NULL AFTER `notes`');
CALL cc_add_column_if_missing('credit_card_rewards', 'corrected_at', 'DATETIME DEFAULT NULL AFTER `correction_reason`');
CALL cc_add_column_if_missing('credit_card_rewards', 'corrected_by', 'INT DEFAULT NULL AFTER `corrected_at`');
CALL cc_add_index_if_missing('credit_card_rewards', 'uniq_cc_rewards_bill', 'UNIQUE KEY `uniq_cc_rewards_bill` (`org_id`, `bill_id`)');

CALL cc_add_column_if_missing('credit_card_reminders', 'reminder_offset', 'SMALLINT NOT NULL DEFAULT 0 AFTER `reminder_type`');
CALL cc_add_column_if_missing('credit_card_reminders', 'outstanding_amount', 'DECIMAL(15,2) NOT NULL DEFAULT 0.00 AFTER `message`');
CALL cc_add_column_if_missing('credit_card_reminders', 'is_read', 'TINYINT(1) NOT NULL DEFAULT 0 AFTER `outstanding_amount`');
CALL cc_add_column_if_missing('credit_card_reminders', 'read_at', 'DATETIME DEFAULT NULL AFTER `is_read`');
CALL cc_add_column_if_missing('credit_card_reminders', 'read_by', 'INT DEFAULT NULL AFTER `read_at`');
CALL cc_add_index_if_missing('credit_card_reminders', 'uniq_cc_reminders_bill_offset', 'UNIQUE KEY `uniq_cc_reminders_bill_offset` (`org_id`, `bill_id`, `reminder_offset`)');

CREATE TABLE IF NOT EXISTS `credit_card_reminder_reads` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `org_id` INT UNSIGNED NOT NULL DEFAULT 1,
  `reminder_id` INT UNSIGNED NOT NULL,
  `user_id` INT NOT NULL,
  `read_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_cc_reminder_reads_user` (`reminder_id`, `user_id`),
  KEY `idx_cc_reminder_reads_org` (`org_id`, `user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `credit_card_settings` (`org_id`, `setting_key`, `setting_value`)
SELECT 1, seed.setting_key, seed.setting_value
FROM (
  SELECT 'currency' AS setting_key, 'INR' AS setting_value
  UNION ALL SELECT 'reminder_days_before', '3'
  UNION ALL SELECT 'organization_name', 'Multizone Travels'
  UNION ALL SELECT 'reminder_7_days', '1'
  UNION ALL SELECT 'reminder_3_days', '1'
  UNION ALL SELECT 'reminder_1_day', '1'
  UNION ALL SELECT 'reminder_due_date', '1'
  UNION ALL SELECT 'reminder_after_due', '1'
) AS seed
WHERE NOT EXISTS (
  SELECT 1 FROM `credit_card_settings` existing
  WHERE existing.org_id = 1 AND existing.setting_key = seed.setting_key
);

DROP PROCEDURE IF EXISTS cc_add_column_if_missing;
DROP PROCEDURE IF EXISTS cc_add_index_if_missing;
