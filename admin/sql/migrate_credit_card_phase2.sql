-- Credit Card Management — Phase 2 card master columns
-- Non-destructive. Safe to run more than once.
-- Preserves existing credit_cards rows.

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

CALL cc_add_column_if_missing('credit_cards', 'holder_name', 'VARCHAR(120) DEFAULT NULL AFTER `card_name`');
CALL cc_add_column_if_missing('credit_cards', 'statement_day', 'TINYINT UNSIGNED DEFAULT NULL AFTER `available_limit`');
CALL cc_add_column_if_missing('credit_cards', 'due_day', 'TINYINT UNSIGNED DEFAULT NULL AFTER `statement_day`');
CALL cc_add_column_if_missing('credit_cards', 'remarks', 'VARCHAR(500) DEFAULT NULL AFTER `status`');

ALTER TABLE `credit_cards`
  MODIFY `last4` CHAR(4) NOT NULL,
  MODIFY `credit_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  MODIFY `available_limit` DECIMAL(15,2) NOT NULL DEFAULT 0.00;

DROP PROCEDURE IF EXISTS cc_add_column_if_missing;
