-- Credit Card Management — Phase 6 payment history
-- Non-destructive. Safe to run more than once.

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

DELIMITER ;

CALL cc_add_column_if_missing('credit_card_payments', 'reversed_at', 'DATETIME DEFAULT NULL AFTER `status`');
CALL cc_add_column_if_missing('credit_card_payments', 'reversed_by', 'INT DEFAULT NULL AFTER `reversed_at`');
CALL cc_add_column_if_missing('credit_card_payments', 'reversal_reason', 'VARCHAR(500) DEFAULT NULL AFTER `reversed_by`');
CALL cc_add_column_if_missing('credit_card_payments', 'corrected_at', 'DATETIME DEFAULT NULL AFTER `reversal_reason`');
CALL cc_add_column_if_missing('credit_card_payments', 'corrected_by', 'INT DEFAULT NULL AFTER `corrected_at`');
CALL cc_add_column_if_missing('credit_card_payments', 'correction_reason', 'VARCHAR(500) DEFAULT NULL AFTER `corrected_by`');

DROP PROCEDURE IF EXISTS cc_add_column_if_missing;
